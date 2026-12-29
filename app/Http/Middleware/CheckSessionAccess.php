<?php

namespace App\Http\Middleware;

use App\Actions\Access\SessionAccess;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class CheckSessionAccess
{
    public function __construct(private SessionAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->access->guard();
        $session = $request->session();
        $hadLogin = $session->has($guard->getName());

        if (($user = $guard->user()) instanceof User) {
            if ($this->access->canSignIn($user) && ! $hadLogin && $guard->viaRemember()
                && ! $session->has(SessionAccess::VERSION)) {
                $this->access->complete($request, $user);
            }

            if (! $this->access->canSignIn($user) || $session->get(SessionAccess::VERSION) !== $user->access_version) {
                $guard->logoutCurrentDevice();
                $session->invalidate();
                $session->regenerateToken();
            } elseif ($request->routeIs('logout')) {
                $this->access->forgetSessionChallenges($request, $user);
            } elseif ($user->must_change_password && ! $request->routeIs('user-password.edit', 'user-password.update')) {
                abort(403, 'Сначала необходимо сменить пароль.');
            } elseif ($request->routeIs('profile.update', 'user-password.update', 'two-factor.enable', 'two-factor.confirm', 'two-factor.disable')) {
                return DB::transaction(function () use ($request, $next, $guard, $session, $user): Response {
                    $current = User::query()->lockForUpdate()->find($user->id);

                    if ($current === null || ! $this->access->canSignIn($current)
                        || $session->get(SessionAccess::VERSION) !== $current->access_version) {
                        $guard->logoutCurrentDevice();
                        $session->invalidate();
                        $session->regenerateToken();

                        return $request->expectsJson()
                            ? response()->json(['message' => 'Войдите заново.'], 401)
                            : to_route('login');
                    }

                    abort_if($current->must_change_password && ! $request->routeIs('user-password.update'), 403);
                    $guard->setUser($current);

                    return $next($request);
                });
            }
        }

        if ($request->routeIs('login.store')) {
            $session->forget(['login.id', 'login.remember', SessionAccess::LOGIN_VERSION]);

            return DB::transaction(fn () => $next($request));
        }

        if ($request->routeIs('two-factor.login', 'two-factor.login.store') && $session->has('login.id')) {
            return DB::transaction(function () use ($request, $next, $session): Response {
                $candidate = User::query()->lockForUpdate()->find($session->get('login.id'));

                if (! $candidate instanceof User || ! $this->access->canSignIn($candidate)
                    || $session->get(SessionAccess::LOGIN_VERSION) !== $candidate->access_version
                    || ! $candidate->hasEnabledTwoFactorAuthentication()) {
                    $session->forget(['login.id', 'login.remember', SessionAccess::LOGIN_VERSION]);

                    return $request->expectsJson()
                        ? response()->json(['message' => 'Войдите заново.'], 401)
                        : to_route('login');
                }

                return $next($request);
            });
        }

        return $next($request);
    }
}
