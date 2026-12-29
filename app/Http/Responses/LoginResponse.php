<?php

namespace App\Http\Responses;

use App\Actions\Access\SessionAccess;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();
        app(SessionAccess::class)->complete($request, $user);

        if ($user->must_change_password) {
            $request->session()->forget('url.intended');

            return $request->wantsJson()
                ? new JsonResponse(['redirect' => route('user-password.edit')])
                : to_route('user-password.edit');
        }

        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false], 200)
            : redirect()->intended(Fortify::redirects('login'));
    }
}
