<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('an administrator reaches the community directly without a team', function () {
    $user = User::factory()->create();
    DB::table('community_settings')->insert(['id' => 1, 'community_name' => 'СНТ Сосны']);
    $group = DB::table('access_groups')->insertGetId(['name' => 'Администраторы', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['user_id' => $user->id, 'group_id' => $group]);

    $this->withCompletedLogin($user)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')->where('name', 'СНТ Сосны')
        ->where('auth.access.superadmin', true)
        ->missing('currentTeam')->missing('teams')->missing('pendingInvitations')
        ->missing('auth.user.current_team_id')->missing('statement')->missing('balances')->missing('payments'));
    foreach (['access.users.index', 'access.groups.index', 'community.edit', 'profile.edit'] as $name) {
        $this->get(route($name))->assertOk();
    }
});

test('home reflects section permissions and administration stays protected', function (bool $reader) {
    $user = User::factory()->create();
    if ($reader) {
        $group = DB::table('access_groups')->insertGetId(['name' => 'Читатели']);
        DB::table('access_group_members')->insert(['user_id' => $user->id, 'group_id' => $group]);
        DB::table('access_group_permissions')->insert(['group_id' => $group, 'section_code' => 'statement', 'level' => 1]);
    }

    $this->withCompletedLogin($user)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')->where('auth.access.superadmin', false)
        ->where('auth.access.sections', $reader ? ['statement' => 1] : []));
    foreach (['access.users.index', 'access.groups.index', 'community.edit'] as $name) {
        $this->get(route($name))->assertForbidden();
    }
    $this->get(route('profile.edit'))->assertOk();
})->with([true, false]);

test('login preserves permitted destinations until all required checks are complete', function (bool $mandatory, string $target, string $expected) {
    $initial = Str::random(24);
    $user = User::factory()->create(['password' => $initial, 'must_change_password' => $mandatory]);
    $this->get($target)->assertRedirect(route('login'));
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => $initial]);

    if ($mandatory) {
        $response->assertRedirect(route('user-password.edit'));
        $this->get('/')->assertForbidden();
        $this->get(route('profile.edit'))->assertForbidden();
        $next = Str::random(24);
        $response = $this->put(route('user-password.update'), [
            'current_password' => $initial, 'password' => $next, 'password_confirmation' => $next,
        ]);
    }

    $response->assertRedirect(url($expected));
    $this->get($expected)->assertOk();
    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->get('/')->assertRedirect(route('login'));
})->with([false, true])->with([
    'home' => ['/', '/'],
    'profile' => ['/settings/profile?from=menu', '/settings/profile?from=menu'],
    'forbidden' => ['/access/users', '/'],
]);

test('a foreign destination is discarded', function () {
    $initial = Str::random(24);
    $user = User::factory()->create(['password' => $initial]);
    $this->withSession(['url.intended' => 'https://outside.invalid/settings/profile'])
        ->post(route('login.store'), ['email' => $user->email, 'password' => $initial])
        ->assertRedirect(route('home'));
});

test('a disabled session cannot reload home', function () {
    $user = User::factory()->create();
    $this->withCompletedLogin($user)->get('/')->assertOk();
    $user->update(['is_enabled' => false]);
    Auth::forgetGuards();
    $this->get('/')->assertRedirect(route('login'))->assertDontSee('dashboard');
    $this->assertGuest();
});

test('the legacy dashboard is absent for guests and signed in users', function () {
    $this->get('/dashboard')->assertNotFound();
    $this->withCompletedLogin(User::factory()->create())->get('/dashboard')->assertNotFound();
    expect(route('home', absolute: false))->toBe('/');
});
