<?php

namespace App\Http\Controllers\Access;

use App\Actions\Access\SectionAccess;
use App\Actions\Access\SessionAccess;
use App\Actions\Access\SuperadminAccess;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class UserController
{
    use PasswordValidationRules, ProfileValidationRules;

    public function index(): Response
    {
        return Inertia::render('access/users/index', [
            'users' => User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'is_enabled']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('access/users/form', [
            'account' => null,
            'groups' => $this->groups(),
            'selected' => [],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, SuperadminAccess $access, SectionAccess $sections): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            ...$this->accountRules(),
            'email' => $this->emailRules(),
            ...$this->assignmentRules(),
        ], [
            'email.unique' => 'Пользователь с таким адресом уже существует.',
            'email.email' => 'Укажите корректный адрес электронной почты.',
            'groups.*' => 'Проверьте выбранные группы.',
        ]);

        try {
            $id = DB::transaction(function () use ($request, $data, $access, $sections): int {
                $actor = $request->user();
                $sections->lockAdministrator($actor);
                if (DB::table('users')->whereRaw('LOWER(TRIM(email)) = ?', [$data['email']])->exists()) {
                    throw ValidationException::withMessages(['email' => 'Пользователь с таким адресом уже существует.']);
                }

                $target = User::query()->forceCreate([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'must_change_password' => (bool) $data['must_change_password'],
                    'password' => Hash::make($data['password']),
                ]);
                $access->change(
                    $actor->id, $target->id,
                    enabled: (bool) $data['is_enabled'],
                    groups: array_values(array_map('intval', $data['groups'])),
                    actorVersion: $actor->access_version,
                );

                return $target->id;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Пользователь с таким адресом уже существует.']);
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['groups' => $error->getMessage()]);
        }

        return to_route('access.users.edit', $id);
    }

    public function password(Request $request, int $user, SectionAccess $access, SessionAccess $sessions): RedirectResponse
    {
        $data = $request->validate($this->assignmentRules());
        $actor = $request->user();

        DB::transaction(function () use ($data, $actor, $user, $access, $sessions): void {
            $access->lockAdministrator($actor);
            $target = User::query()->lockForUpdate()->findOrFail($user);
            if ($target->password !== null && Hash::check($data['password'], $target->password)) {
                throw ValidationException::withMessages(['password' => 'Укажите другой пароль.']);
            }

            $target->forceFill([
                'password' => Hash::make($data['password']),
                'must_change_password' => (bool) $data['must_change_password'],
            ])->save();

            DB::table('passkeys')->where('user_id', $user)->delete();
            DB::table('password_reset_tokens')->where('email', $target->email)->delete();
            $sessions->revoke($user);
        }, attempts: 3);

        if ($actor->id === $user) {
            $sessions->guard()->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Новый пароль установлен.']);

        return to_route('access.users.edit', $user);
    }

    /** @return array<string, mixed> */
    private function assignmentRules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
            'must_change_password' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function accountRules(): array
    {
        return [
            'name' => $this->nameRules(),
            'is_enabled' => ['required', 'boolean'],
            'groups' => ['present', 'array', 'list'],
            'groups.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /** @return Collection<int, \stdClass> */
    private function groups(): Collection
    {
        return DB::table('access_groups')->orderByDesc('system_code')->orderBy('name')->get(['id', 'name']);
    }

    public function edit(int $user): Response
    {
        $target = User::query()->findOrFail($user);
        $selected = DB::table('access_group_members')->where('user_id', $user)->pluck('group_id');

        return Inertia::render('access/users/form', [
            'account' => $target->only(['id', 'name', 'email', 'is_enabled']),
            'groups' => $this->groups(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'selected' => $selected,
        ]);
    }

    public function update(Request $request, int $user, SuperadminAccess $access): RedirectResponse
    {
        $data = $request->validate([
            ...$this->accountRules(),
            'email' => ['missing'],
            'password' => ['missing'],
            'must_change_password' => ['missing'],
            'two_factor_secret' => ['missing'],
        ], [
            'name.required' => 'Укажите имя пользователя.',
            'name.max' => 'Имя должно содержать не более 255 символов.',
            'groups.*' => 'Проверьте список выбранных групп.',
        ]);

        $actor = $request->user();
        try {
            $access->change(
                $actor->id, $user,
                enabled: (bool) $data['is_enabled'],
                name: $data['name'],
                groups: array_values(array_map('intval', $data['groups'])),
                actorVersion: $actor->access_version,
            );
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['groups' => $error->getMessage()]);
        }

        if ($actor->id === $user) {
            $actor->refresh();
            if (! $actor->is_enabled) {
                return to_route('login');
            }

            if ($actor->cannot('manage-access')) {
                return to_route('dashboard');
            }
        }

        return to_route('access.users.edit', $user);
    }
}
