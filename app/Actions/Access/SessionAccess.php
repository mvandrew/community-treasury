<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class SessionAccess
{
    public const VERSION = 'access.version';

    public const LOGIN_VERSION = 'login.access_version';

    public function guard(): SessionGuard
    {
        $guard = Auth::guard(config('fortify.guard'));

        if (! $guard instanceof SessionGuard) {
            throw new LogicException('The application requires a session guard.');
        }

        return $guard;
    }

    public function canSignIn(User $user): bool
    {
        return $user->is_enabled && $user->password !== null && trim($user->password) !== '';
    }

    public function complete(Request $request, User $user): void
    {
        $request->session()->forget(['login.id', 'login.remember', self::LOGIN_VERSION]);
        $request->session()->put(self::VERSION, $user->access_version);
    }

    public function revoke(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $user->forceFill([
                'access_version' => $user->access_version + 1,
                'remember_token' => Str::random(60),
            ])->save();

            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))->where('user_id', $userId)->delete();
            DB::table('auth_challenges')->where('user_id', $userId)->delete();
        });
    }

    public function forgetSessionChallenges(Request $request, User $user): void
    {
        DB::table('auth_challenges')->where('user_id', $user->id)
            ->where('context_digest', hash('sha256', $request->session()->getId(), binary: true))
            ->delete();
    }

    public function renewCurrent(Request $request, User $user): void
    {
        $user->refresh();
        $guard = $this->guard();
        $guard->logoutCurrentDevice();
        $guard->login($user);
        $this->complete($request, $user);
    }
}
