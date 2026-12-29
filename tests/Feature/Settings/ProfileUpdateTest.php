<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('a user without groups can rename only their own profile and keep the session', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->withCompletedLogin($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->component('settings/profile')
            ->where('auth.user.id', $user->id)->where('auth.access.superadmin', false)
            ->where('twoFactorMethod', null)->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes'));
    $this->get(route('appearance.edit'))->assertInertia(fn (Assert $page) => $page->component('settings/appearance'));

    $this->patch(route('profile.update'), ['name' => '  Новое имя  ', 'id' => $other->id])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Новое имя', 'email' => $user->email]);
    expect($user->refresh()->email_verified_at)->not->toBeNull();
    $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => $other->name]);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('auth.user.name', 'Новое имя'));
    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});

test('profile updates reject protected fields and cannot grant group membership', function () {
    $user = User::factory()->create();
    $group = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор', 'system_code' => 'superadmin']);
    $this->withCompletedLogin($user);
    foreach (['email' => 'other@example.test', 'groups' => [$group], 'is_enabled' => false,
        'timezone' => 'UTC', 'two_factor_method' => 'email'] as $field => $value) {
        $this->patchJson(route('profile.update'), ['name' => 'Подмена', $field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }
    $this->assertDatabaseHas('users', [
        'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_enabled' => 1, 'two_factor_method' => null,
    ]);
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $user->id]);
    $this->get(route('community.edit'))->assertForbidden();
});

test('the profile reports only the confirmed second factor method', function (?string $method, bool $confirmed, ?string $expected) {
    $user = User::factory()->withTwoFactor()->create([
        'two_factor_method' => $method,
        'two_factor_confirmed_at' => $confirmed ? now() : null,
    ]);
    $this->withCompletedLogin($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('twoFactorMethod', $expected)
            ->missing('auth.user.two_factor_secret')->missing('auth.user.two_factor_recovery_codes'));
})->with([
    'legacy Fortify' => [null, true, 'totp'],
    'unconfirmed' => [null, false, null],
    'email' => ['email', true, 'email'],
    'totp' => ['totp', true, 'totp'],
]);

test('a user cannot delete their own account', function () {
    $user = User::factory()->create();

    $this->withCompletedLogin($user)
        ->delete('/settings/profile', ['password' => 'password'])
        ->assertMethodNotAllowed();

    $this->assertAuthenticatedAs($user);
    $this->assertModelExists($user);
});
