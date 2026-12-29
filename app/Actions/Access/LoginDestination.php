<?php

namespace App\Actions\Access;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class LoginDestination
{
    private const KEY = 'login.destination';

    public static function remember(Request $request): void
    {
        // Пока ожидается второй фактор, новый гостевой запрос может заменить url.intended.
        $session = $request->session();
        $session->put(self::KEY, $session->pull('url.intended'));
    }

    public static function redirect(Request $request): RedirectResponse
    {
        $fallback = Fortify::redirects('login');
        $url = $request->session()->pull(self::KEY);

        if (! is_string($url) || ! str_starts_with($url, $request->root().'/') || str_contains($url, '\\')) {
            return redirect($fallback);
        }

        try {
            $route = Route::getRoutes()->match(Request::create($url));
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return redirect($fallback);
        }

        if ($route->named('access.*', 'community.edit') && ! Gate::allows('manage-access')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'У вас нет доступа к запрошенной странице.']);

            return redirect($fallback);
        }

        return $route->named('home', 'profile.edit', 'appearance.edit', 'security.edit', 'community.edit', 'access.*')
            ? redirect($url)
            : redirect($fallback);
    }
}
