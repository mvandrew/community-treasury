<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('login document starts in the selected theme', function () {
    $dark = $this->withUnencryptedCookie('appearance', 'dark')
        ->get(route('login'));
    $light = $this->withUnencryptedCookie('appearance', 'light')
        ->get(route('login'));

    $dark->assertOk();
    $light->assertOk();
    expect($dark->getContent())->toMatch('/<html\b[^>]*\bclass="dark"/')
        ->and($light->getContent())->not->toMatch('/<html\b[^>]*\bclass="dark"/');
});

test('login ignores team invitation context', function () {
    $this->get(route('login', ['invitation' => 'example']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('teamInvitation'),
        );
});

test('a user without a team can sign in and open their profile', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home'))
        ->assertCookieMissing(Auth::guard()->getRecallerName());
    expect($user->refresh()->current_team_id)->toBeNull();
    $this->assertDatabaseCount('teams', 0);
    $this->assertDatabaseCount('team_members', 0);
    $this->get(route('profile.edit'))->assertOk();
});

test('passkey login response can resolve the default destination without a team', function () {
    $user = User::factory()->create();

    $request = Request::create(route('login', absolute: false), 'GET', server: [
        'HTTP_ACCEPT' => 'application/json',
    ]);
    $request->setLaravelSession($this->app['session.store']);
    $request->setUserResolver(fn () => $user);

    $jsonResponse = app(PasskeyLoginResponse::class)->toResponse($request);

    expect($jsonResponse->getData()->redirect)->toBe(route('home'));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->withCompletedLogin($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('home'));
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('remembered login works after the session ends and is revoked at logout', function () {
    $user = User::factory()->create();
    $cookieName = Auth::guard()->getRecallerName();

    $login = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => 'on',
    ])->assertCookie($cookieName);
    $cookie = $login->getCookie($cookieName, decrypt: false)->getValue();

    session()->flush();
    Auth::forgetGuards();

    $this->withUnencryptedCookie($cookieName, $cookie)
        ->get(route('home'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    $this->assertAuthenticatedAs($user);

    $this->post(route('logout'))->assertCookieExpired($cookieName);
    Auth::forgetGuards();

    $this->withUnencryptedCookie($cookieName, $cookie)
        ->get(route('home'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});
