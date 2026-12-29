<?php

use App\Actions\Access\SessionAccess;
use App\Actions\Access\SuperadminAccess;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->system = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['group_id' => $this->system, 'user_id' => $this->admin->id]);
    $this->group = DB::table('access_groups')->insertGetId(['name' => 'Кассиры']);
});

test('the list and card expose only account details and changes replace membership', function () {
    $user = User::factory()->create();
    $this->withCompletedLogin($this->admin)->get(route('access.users.index'))
        ->assertInertia(fn (Assert $page) => $page->component('access/users/index')->has('users', 2)
            ->missing('users.0.password')->missing('users.0.two_factor_secret'));

    $data = ['name' => 'Новое имя', 'is_enabled' => true, 'groups' => [$this->group, $this->system]];
    $this->patch(route('access.users.update', $user), $data)->assertRedirect(route('access.users.edit', $user));
    $this->get(route('access.users.edit', $user))->assertInertia(fn (Assert $page) => $page
        ->component('access/users/form')->where('account.name', 'Новое имя')->where('account.email', $user->email)
        ->missing('account.password')->missing('account.two_factor_secret')->has('groups', 2)->has('selected', 2));
    $this->patch(route('access.users.update', $user), [...$data, 'groups' => []])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $user->id]);
    expect($user->refresh()->access_version)->toBe(1);
});

test('direct access to user management requires a superadmin', function () {
    $user = User::factory()->create();
    $this->get(route('access.users.index'))->assertRedirect(route('login'));
    $this->withCompletedLogin($user)->get(route('access.users.index'))->assertForbidden();
    $this->get(route('access.users.edit', $this->admin))->assertForbidden();
    $this->patchJson(route('access.users.update', $user), [
        'name' => 'Подмена', 'is_enabled' => true, 'groups' => [$this->system],
    ])->assertForbidden();
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $user->id]);
});

test('invalid groups and identity changes cannot partially update a user', function () {
    $user = User::factory()->create();
    $url = route('access.users.update', $user);
    $this->withCompletedLogin($this->admin);
    $data = ['name' => 'Изменение', 'is_enabled' => false, 'groups' => [$this->group]];
    $this->patchJson($url, $data + ['email' => null, 'password' => null, 'two_factor_secret' => null])
        ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password', 'two_factor_secret']);
    $this->patchJson($url, [...$data, 'groups' => [$this->group, $this->group + 100]])
        ->assertUnprocessable()->assertJsonValidationErrors('groups');
    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'is_enabled' => 1]);
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $user->id]);
});

test('disabling revokes every session and challenge and enabling requires a fresh login', function () {
    $user = User::factory()->create();
    $url = route('access.users.update', $user);
    $data = ['name' => $user->name, 'is_enabled' => true, 'groups' => [$this->group]];
    $this->withCompletedLogin($this->admin)->patch($url, $data)->assertSessionHasNoErrors();
    foreach (['desktop', 'mobile'] as $id) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }
    DB::table('auth_challenges')->insert([
        'user_id' => $user->id, 'access_version' => 1, 'purpose' => 'login', 'stage' => 'current_factor',
        'created_at' => now(), 'expires_at' => now()->addMinute(),
    ]);
    $this->patch($url, [...$data, 'is_enabled' => false])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('auth_challenges', ['user_id' => $user->id]);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $user->id, 'group_id' => $this->group]);
    expect($user->refresh()->is_enabled)->toBeFalse()->and($user->access_version)->toBe(2);

    $this->patch($url, $data)->assertSessionHasNoErrors();
    $this->actingAs($user->refresh())->withSession([SessionAccess::VERSION => 1])
        ->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $user->id, 'group_id' => $this->group]);
});

test('a command waiting on locks loses authority after the actor is disabled and enabled again', function () {
    $actor = $this->admin;
    $version = $actor->refresh()->access_version;
    $other = User::factory()->create();
    $access = app(SuperadminAccess::class);
    $access->change($actor->id, $other->id, member: true);
    $access->change($other->id, $actor->id, enabled: false);
    $access->change($other->id, $actor->id, enabled: true);

    expect(fn () => $access->change($actor->id, $other->id, name: 'Подмена', groups: [], actorVersion: $version))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => $other->name]);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $other->id, 'group_id' => $this->system]);
});

test('the last administrator cannot be removed or disabled even with an ineligible substitute', function (bool $enabled) {
    $actor = $this->admin;
    foreach ([['password' => null], ['is_enabled' => false]] as $attributes) {
        $other = User::factory()->create($attributes);
        DB::table('access_group_members')->insert(['user_id' => $other->id, 'group_id' => $this->system]);
    }
    $groups = $enabled ? [$this->group] : [$this->group, $this->system];
    $this->withCompletedLogin($actor)->patchJson(route('access.users.update', $actor), [
        'name' => 'Не сохранять', 'is_enabled' => $enabled, 'groups' => $groups,
    ])->assertUnprocessable()->assertJsonValidationErrors('groups');
    $this->assertDatabaseHas('users', ['id' => $actor->id, 'name' => $actor->name, 'is_enabled' => 1, 'access_version' => 1]);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $actor->id, 'group_id' => $this->system]);
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $actor->id, 'group_id' => $this->group]);
})->with([true, false]);

test('with another working admin self removal redirects to an accessible page', function (bool $enabled) {
    $actor = $this->admin;
    $other = User::factory()->create();
    app(SuperadminAccess::class)->change($actor->id, $other->id, member: true);
    $this->withCompletedLogin($actor)->patch(route('access.users.update', $actor), [
        'name' => 'Новое имя', 'is_enabled' => $enabled, 'groups' => $enabled ? [] : [$this->system],
    ])->assertRedirect(route($enabled ? 'dashboard' : 'login'));
    expect($actor->refresh()->is_enabled)->toBe($enabled)->and($actor->name)->toBe('Новое имя');
    $this->get(route('access.users.index'))->assertStatus($enabled ? 403 : 302);
    $this->withCompletedLogin($other)->get(route('access.users.index'))->assertOk();
})->with([true, false]);
