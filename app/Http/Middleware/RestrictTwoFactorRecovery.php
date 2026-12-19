<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RestrictTwoFactorRecovery
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->routeIs('two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes'), 404);

        if ($request->routeIs('two-factor.login.store') && $request->has('recovery_code')) {
            throw ValidationException::withMessages([
                'code' => __('Enter the code from your authenticator application.'),
            ]);
        }

        return $next($request);
    }
}
