<?php

use App\Actions\Access\SessionAccess;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->system = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['group_id' => $this->system, 'user_id' => $this->admin->id]);
    $this->group = DB::table('access_groups')->insertGetId(['name' => 'Кассиры']);
});

function assignedCredentials(bool $required): array
{
    $value = Str::random(24);

    return ['password' => $value, 'password_confirmation' => $value, 'must_change_password' => $required];
}

test('creation normalizes email, assigns groups and respects the initial change choice', function (bool $required) {
    $data = assignedCredentials($required) + [
        'name' => 'Участник', 'email' => '  Example.User@Example.Test  ', 'is_enabled' => true,
        'groups' => [$this->group, $this->system],
    ];
    $this->withCompletedLogin($this->admin)->get(route('access.users.create'))
        ->assertInertia(fn (Assert $page) => $page->component('access/users/form')->where('account', null)->has('groups', 2));
    $this->post(route('access.users.store'), $data)->assertSessionHasNoErrors();
    $user = User::where('email', 'example.user@example.test')->sole();
    expect($user->email_verified_at)->toBeNull()->and($user->must_change_password)->toBe($required)
        ->and(Hash::check($data['password'], $user->password))->toBeTrue();
    foreach ($data['groups'] as $group) {
        $this->assertDatabaseHas('access_group_members', ['user_id' => $user->id, 'group_id' => $group]);
    }
    $this->postJson(route('access.users.store'), [...$data, 'email' => ' EXAMPLE.USER@example.test '])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->assertDatabaseCount('users', 2);
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $data['email'], 'password' => $data['password']])
        ->assertRedirect(route($required ? 'user-password.edit' : 'home'));
    if ($required) {
        $this->get(route('user-password.edit'))->assertInertia(fn (Assert $page) => $page->component('auth/change-password'));
        $this->get(route('appearance.edit'))->assertForbidden();
    } else {
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('appearance.edit'))->assertOk();
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk();
        $this->putJson(route('user-password.update'), ['current_password' => $data['password'], ...$data])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        expect($user->refresh()->access_version)->toBe(1);
        $this->from(route('security.edit'))->put(route('user-password.update'), [
            'current_password' => $data['password'], ...assignedCredentials(false),
        ])->assertSessionHasNoErrors()->assertRedirect(route('security.edit'));
    }
    expect($user->refresh()->email_verified_at)->toBeNull();
})->with([false, true]);

test('creation requires valid membership and an explicit choice and rejects direct commands from members', function () {
    $data = assignedCredentials(true) + [
        'name' => 'Участник', 'email' => 'new@example.test', 'is_enabled' => true, 'groups' => [$this->group + 500],
    ];
    $this->withCompletedLogin($this->admin)->postJson(route('access.users.store'), $data)
        ->assertUnprocessable()->assertJsonValidationErrors('groups');
    $this->assertDatabaseCount('users', 1);
    unset($data['must_change_password']);
    $this->postJson(route('access.users.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('must_change_password');
    $user = User::factory()->create();
    $this->withCompletedLogin($user)->get(route('access.users.create'))->assertForbidden();
    $this->postJson(route('access.users.store'), $data)->assertForbidden();
    $this->putJson(route('access.users.password', $this->admin), assignedCredentials(false))->assertForbidden();
    $this->assertDatabaseCount('users', 2);
});

test('mandatory change survives interruption and errors and renews only the current session', function () {
    $initial = assignedCredentials(true);
    $user = User::factory()->create(['password' => $initial['password'], 'must_change_password' => true]);
    $login = ['email' => $user->email, 'password' => $initial['password']];
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), $login)->assertRedirect(route('user-password.edit'));
    $this->assertAuthenticatedAs($user);
    foreach (['home', 'profile.edit', 'appearance.edit', 'security.edit', 'access.users.index'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
    $this->patchJson(route('profile.update'), ['name' => 'Изменение'])->assertForbidden();
    $this->post(route('logout'))->assertRedirect();
    expect($user->refresh()->must_change_password)->toBeTrue();
    $this->get(route('appearance.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), $login)->assertRedirect(route('user-password.edit'));
    $url = route('user-password.update');
    $this->putJson($url, ['current_password' => Str::random(20), ...assignedCredentials(false)])
        ->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->putJson($url, ['current_password' => $initial['password'], ...$initial])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    expect($user->refresh()->must_change_password)->toBeTrue()->and($user->access_version)->toBe(1);

    $next = assignedCredentials(false);
    $oldSession = session()->getId();
    $this->put($url, ['current_password' => $initial['password'], ...$next])
        ->assertRedirect(route('appearance.edit'))->assertSessionHas(SessionAccess::VERSION, 2);
    expect(session()->getId())->not->toBe($oldSession)
        ->and($user->refresh()->must_change_password)->toBeFalse()
        ->and(Hash::check($initial['password'], $user->password))->toBeFalse()
        ->and(Hash::check($next['password'], $user->password))->toBeTrue();
    $this->get(route('profile.edit'))->assertOk();
    $this->actingAs($user)->withSession([SessionAccess::VERSION => 1])->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), [...$login, 'password' => $next['password']])->assertRedirect(route('profile.edit'));
});

test('administrative replacement revokes outstanding access without enabling the user or modifying other settings', function (bool $required, bool $enabled) {
    $account = User::factory()->withTwoFactor()->create(['is_enabled' => $enabled]);
    $old = $account->password;
    $factor = $account->two_factor_secret;
    $email = $account->email;
    DB::table('access_group_members')->insert(['user_id' => $account->id, 'group_id' => $this->group]);
    DB::table('sessions')->insert(['id' => 'other', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('auth_challenges')->insert([
        'user_id' => $account->id, 'access_version' => 1, 'purpose' => 'login', 'stage' => 'current_factor',
        'created_at' => now(), 'expires_at' => now()->addMinute(),
    ]);
    DB::table('passkeys')->insert([
        'user_id' => $account->id, 'name' => 'Проверка', 'credential_id' => Str::uuid()->toString(), 'credential' => '{}',
    ]);
    DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => Str::random(50)]);
    $data = assignedCredentials($required);
    $this->withCompletedLogin($this->admin)->put(route('access.users.password', $account), $data)
        ->assertSessionHasNoErrors()->assertRedirect(route('access.users.edit', $account));
    $account->refresh();
    expect($account->is_enabled)->toBe($enabled)
        ->and($account->must_change_password)->toBe($required)
        ->and($account->email)->toBe($email)
        ->and($account->two_factor_secret === $factor)->toBeTrue()
        ->and($account->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and($account->access_version)->toBe(2)
        ->and($account->password !== $old)->toBeTrue()
        ->and(Hash::check($data['password'], $account->password))->toBeTrue();
    foreach (['sessions', 'auth_challenges', 'passkeys'] as $table) {
        $this->assertDatabaseMissing($table, ['user_id' => $account->id]);
    }
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $account->id, 'group_id' => $this->group]);
    $this->post(route('logout'));
    $this->from(route('login'))->post(route('login.store'), ['email' => $email, 'password' => $data['password']])
        ->assertRedirect(route($enabled ? 'two-factor.login' : 'login'));
    $this->assertGuest();
})->with([[true, true], [false, true], [false, false]]);

test('the sixth request is blocked after five failures for the normalized login and IP', function () {
    $data = assignedCredentials(false);
    $user = User::factory()->create(['password' => $data['password']]);
    $this->freezeTime();
    for ($i = 1; $i <= 5; $i++) {
        $this->postJson(route('login.store'), [
            'email' => $i % 2 ? strtoupper($user->email) : " $user->email ", 'password' => Str::random(22),
        ])->assertUnprocessable()->assertSessionMissing(SessionAccess::VERSION);
        $this->assertGuest();
    }
    $login = ['email' => $user->email, 'password' => $data['password']];
    $this->postJson(route('login.store'), $login)->assertTooManyRequests();
    $this->assertGuest();
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->travel(61)->seconds();
    $this->postJson(route('login.store'), $login)->assertOk();
    $this->assertAuthenticatedAs($user);
});

test('a replaced password cancels a pending second factor and redirects only after the new challenge', function () {
    $totp = new Google2FA;
    $key = $totp->generateSecretKey();
    $previous = Str::random(24);
    $user = User::factory()->withTwoFactor()->create([
        'password' => $previous, 'two_factor_secret' => encrypt($key),
    ]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => $previous])
        ->assertRedirect(route('two-factor.login'));
    $this->get(route('two-factor.login'))->assertSessionHas('login.id', $user->id)->assertSessionHas(SessionAccess::LOGIN_VERSION, 1);
    $pending = session()->only(['login.id', 'login.remember', SessionAccess::LOGIN_VERSION]);
    $next = assignedCredentials(true);
    $this->withCompletedLogin($this->admin)->put(route('access.users.password', $user), $next)
        ->assertSessionHasNoErrors();
    $this->post(route('logout'));
    Auth::forgetGuards();
    $this->withSession($pending)->get(route('two-factor.login'))->assertRedirect(route('login'))
        ->assertSessionMissing('login.id')->assertSessionMissing(SessionAccess::LOGIN_VERSION);
    $this->assertGuest();
    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => $previous])->assertUnprocessable();
    $this->get(route('appearance.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => $next['password']])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post(route('two-factor.login.store'), ['code' => $totp->getCurrentOtp($key)])
        ->assertRedirect(route('user-password.edit'));
    $this->get(route('profile.edit'))->assertForbidden();
    $this->put(route('user-password.update'), ['current_password' => $next['password'], ...assignedCredentials(false)])
        ->assertRedirect(route('appearance.edit'));
});

test('a remembered browser cannot resume after a voluntary or administrative change', function (bool $byAdmin) {
    $initial = Str::random(24);
    $user = User::factory()->create(['password' => $initial]);
    $login = $this->post(route('login.store'), ['email' => $user->email, 'password' => $initial, 'remember' => 'on']);
    $guard = Auth::guard();
    $cookie = $login->getCookie($guard->getRecallerName(), decrypt: false);
    expect($cookie)->not->toBeNull();
    $next = assignedCredentials(false);
    if ($byAdmin) {
        $this->withCompletedLogin($this->admin)->put(route('access.users.password', $user), $next)->assertSessionHasNoErrors();
    } else {
        $this->from(route('security.edit'))->put(route('user-password.update'), ['current_password' => $initial, ...$next])
            ->assertSessionHasNoErrors();
        $this->get(route('profile.edit'))->assertOk();
    }
    $this->app['session.store']->flush();
    Auth::forgetGuards();
    $this->withUnencryptedCookie($guard->getRecallerName(), $cookie->getValue())
        ->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => $initial])->assertUnprocessable();
    $this->assertGuest();
})->with([false, true]);

test('assigning a password to oneself revokes the acting session', function () {
    $this->withCompletedLogin($this->admin)->put(route('access.users.password', $this->admin), assignedCredentials(true))
        ->assertRedirect(route('login'));
    $this->assertGuest();
    expect($this->admin->refresh()->must_change_password)->toBeTrue();
});

test('an administrator cannot reassign the same password or submit an incomplete replacement', function () {
    $old = assignedCredentials(true);
    $account = User::factory()->create(['password' => $old['password'], 'must_change_password' => true]);
    $url = route('access.users.password', $account);
    $this->withCompletedLogin($this->admin)->putJson($url, [...$old, 'must_change_password' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $data = assignedCredentials(false);
    unset($data['must_change_password']);
    $this->putJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('must_change_password');
    $this->putJson($url, [...$data, 'must_change_password' => false, 'password_confirmation' => Str::random(24)])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    expect($account->refresh()->access_version)->toBe(1)
        ->and($account->must_change_password)->toBeTrue()
        ->and(Hash::check($old['password'], $account->password))->toBeTrue();
});

test('the ordinary user editor never assigns a password or a change flag', function () {
    $account = User::factory()->create();
    $initial = $account->password;
    $this->withCompletedLogin($this->admin)->patchJson(route('access.users.update', $account), [
        'name' => $account->name, 'is_enabled' => true, 'groups' => [], ...assignedCredentials(true),
    ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'must_change_password']);
    expect($account->refresh()->must_change_password)->toBeFalse()
        ->and($initial === $account->password)->toBeTrue();
});
