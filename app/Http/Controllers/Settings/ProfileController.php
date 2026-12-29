<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $method = $user->getAttribute('two_factor_method');

        return Inertia::render('settings/profile', [
            'twoFactorMethod' => $user->two_factor_confirmed_at === null
                ? null
                : ($method ?? ($user->hasEnabledTwoFactorAuthentication() ? 'totp' : null)),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Профиль обновлён.']);

        return to_route('profile.edit');
    }
}
