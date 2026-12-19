<?php

use App\Actions\Access\SessionAccess;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

test('a session without a version or with an outdated version cannot open the profile', function (?int $version) {
    $user = User::factory()->create();
    $this->actingAs($user);
    if ($version !== null) {
        $this->withSession([SessionAccess::VERSION => $version]);
    }

    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
})->with([[null], [0]]);

test('revocation survives restoration of an older session and invalidates stored checks', function () {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => str_repeat('r', 60)])->save();
    DB::table('sessions')->insert(['id' => 'previous', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('auth_challenges')->insert([
        'user_id' => $user->id, 'access_version' => 1, 'purpose' => 'login', 'stage' => 'current_factor',
        'created_at' => now(), 'expires_at' => now()->addMinute(),
    ]);

    $this->withCompletedLogin($user);
    app(SessionAccess::class)->revoke($user->id);
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('auth_challenges', ['user_id' => $user->id]);
    expect($user->refresh()->access_version)->toBe(2)
        ->and($user->getRememberToken())->not->toBe(str_repeat('r', 60));

    $this->actingAs($user)->withSession([SessionAccess::VERSION => 1])
        ->get(route('profile.edit'))->assertRedirect(route('login'));
});

test('disabled accounts cannot finish the password or TOTP step', function () {
    $totp = new Google2FA;
    $key = $totp->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($key)]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->get(route('profile.edit'))->assertRedirect(route('login'));

    $user->forceFill(['is_enabled' => false])->save();
    $this->postJson(route('two-factor.login.store'), ['code' => $totp->getCurrentOtp($key)])
        ->assertUnauthorized();
    $this->assertGuest();
    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable();
    $this->assertGuest();
});

test('a changed access version invalidates a pending TOTP step even for an active account', function () {
    $totp = new Google2FA;
    $key = $totp->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt($key)]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    app(SessionAccess::class)->revoke($user->id);
    $this->postJson(route('two-factor.login.store'), ['code' => $totp->getCurrentOtp($key)])
        ->assertUnauthorized();
    $this->assertGuest();
});

test('server permission checks and Inertia respect current group membership', function () {
    Route::middleware(['web', 'auth'])->post('/test-access/payments', function () {
        Gate::authorize('access-section', ['payments', 2]);

        return response()->noContent();
    });
    Route::middleware(['web', 'auth', 'can:manage-access'])
        ->post('/test-access/admin', fn () => response()->noContent());

    $user = User::factory()->create();
    $view = DB::table('access_groups')->insertGetId(['name' => 'View']);
    $edit = DB::table('access_groups')->insertGetId(['name' => 'Edit']);
    DB::table('access_group_permissions')->insert([
        ['group_id' => $view, 'section_code' => 'payments', 'level' => 1],
        ['group_id' => $edit, 'section_code' => 'payments', 'level' => 2],
        ['group_id' => $edit, 'section_code' => 'cash', 'level' => 2],
    ]);
    DB::table('access_group_members')->insert([
        ['user_id' => $user->id, 'group_id' => $view],
        ['user_id' => $user->id, 'group_id' => $edit],
    ]);

    $this->withCompletedLogin($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.access.sections.payments', 2)
            ->where('auth.access.sections.cash', 2)->where('auth.access.superadmin', false));
    $this->post('/test-access/payments')->assertNoContent();
    $this->post('/test-access/admin')->assertForbidden();

    DB::table('access_group_members')->where('group_id', $edit)->delete();
    $this->post('/test-access/payments')->assertForbidden();
    $this->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.access.sections.payments', 1)
            ->missing('auth.access.sections.cash'));
    $this->assertAuthenticatedAs($user);
});

test('mandatory password change blocks a superadmin until the password changes', function () {
    Route::middleware(['web', 'auth', 'can:manage-access'])
        ->post('/test-access/admin', fn () => response()->noContent());
    $admin = User::factory()->create(['must_change_password' => true]);
    $group = DB::table('access_groups')->insertGetId(['name' => 'System', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['user_id' => $admin->id, 'group_id' => $group]);

    $this->withCompletedLogin($admin)->post('/test-access/admin')->assertForbidden();
    $this->get(route('profile.edit'))->assertForbidden();
    $this->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'replacement-password', 'password_confirmation' => 'replacement-password',
    ])->assertRedirect();
    expect($admin->refresh()->must_change_password)->toBeFalse()
        ->and($admin->access_version)->toBe(2);
    $this->post('/test-access/admin')->assertNoContent();
});

test('global revocation rejects a previously issued remember cookie', function () {
    $user = User::factory()->create();
    $guard = Auth::guard();
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
    $cookie = $response->getCookie($guard->getRecallerName(), decrypt: false);
    expect($cookie)->not->toBeNull();

    app(SessionAccess::class)->revoke($user->id);
    $this->app['session.store']->flush();
    Auth::forgetGuards();
    $this->withUnencryptedCookie($guard->getRecallerName(), $cookie->getValue())
        ->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('logout removes pending checks for the current session only', function () {
    $user = User::factory()->create();
    $this->withCompletedLogin($user);
    $sessionId = session()->getId();

    $challenge = [
        'user_id' => $user->id, 'access_version' => 1, 'purpose' => 'login', 'stage' => 'current_factor',
        'created_at' => now(), 'expires_at' => now()->addMinute(),
    ];
    $current = DB::table('auth_challenges')->insertGetId($challenge + [
        'context_digest' => hash('sha256', $sessionId, binary: true),
    ]);
    $other = DB::table('auth_challenges')->insertGetId($challenge + [
        'context_digest' => hash('sha256', 'other-session', binary: true),
    ]);

    $this->withCookie(config('session.cookie'), $sessionId)->post(route('logout'))->assertRedirect();
    $this->assertDatabaseMissing('auth_challenges', ['id' => $current]);
    $this->assertDatabaseHas('auth_challenges', ['id' => $other]);
});
