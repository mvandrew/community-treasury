<?php

namespace App\Providers;

use App\Actions\Access\LoginDestination;
use App\Actions\Access\SessionAccess;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Http\Responses\VerifyEmailResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->singleton(VerifyEmailResponseContract::class, VerifyEmailResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::authenticateUsing($this->authenticate(...));
        Event::listen(TwoFactorAuthenticationConfirmed::class, $this->renewAfterFactorChange(...));
        Event::listen(TwoFactorAuthenticationDisabled::class, $this->renewAfterFactorChange(...));
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function renewAfterFactorChange(TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled $event): void
    {
        if (! $event->user->wasChanged('two_factor_confirmed_at')) {
            return;
        }

        $access = app(SessionAccess::class);
        $access->revoke($event->user->id);
        $access->renewCurrent(request(), $event->user);
    }

    private function authenticate(Request $request): ?User
    {
        $validated = $request->attributes->get(User::class);
        if ($validated instanceof User) {
            return $validated;
        }

        $access = app(SessionAccess::class);
        $provider = $access->guard()->getProvider();
        $credentials = $request->only(Fortify::username(), 'password');
        $email = Str::lower(trim($credentials[Fortify::username()]));
        $user = User::query()->where('email', $email)->lockForUpdate()->first();

        if ($user === null || ! $access->canSignIn($user) || ! $provider->validateCredentials($user, $credentials)) {
            return null;
        }

        if (config('hashing.rehash_on_login', true)) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        LoginDestination::remember($request);
        $request->session()->put(SessionAccess::LOGIN_VERSION, $user->access_version);
        $request->attributes->set(User::class, $user);

        return $user;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower(trim($request->string(Fortify::username())->toString())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
