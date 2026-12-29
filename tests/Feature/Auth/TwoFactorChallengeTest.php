<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
});

test('two factor challenge redirects to login when not authenticated', function () {
    $response = $this->get(route('two-factor.login'));

    $response->assertRedirect(route('login'));
});

test('two factor challenge can be rendered', function () {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-challenge'),
        );
});

test('remembered access is issued only after TOTP and recovery codes cannot sign in', function () {
    $totp = new Google2FA;
    $key = $totp->generateSecretKey();
    $user = User::factory()->withTwoFactor()->create([
        'two_factor_secret' => encrypt($key),
    ]);
    $cookieName = Auth::guard()->getRecallerName();
    $this->get(route('appearance.edit'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ])->assertRedirect(route('two-factor.login'))->assertCookieMissing($cookieName);

    $this->postJson(route('two-factor.login.store'), [
        'recovery_code' => $user->recoveryCodes()[0],
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->assertGuest();
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('profile.edit'))->assertRedirect(route('login'));

    $this->post(route('two-factor.login.store'), [
        'code' => $totp->getCurrentOtp($key),
    ])->assertRedirect(route('appearance.edit'))->assertCookie($cookieName);
    $this->assertAuthenticatedAs($user);
});

test('authenticated users cannot read or regenerate recovery codes', function () {
    $user = User::factory()->withTwoFactor()->create();
    $before = $user->two_factor_recovery_codes;

    $this->withCompletedLogin($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get('/user/two-factor-recovery-codes')->assertNotFound();
    $this->post('/user/two-factor-recovery-codes')->assertNotFound();

    expect($user->refresh()->two_factor_recovery_codes)->toBe($before);
});
