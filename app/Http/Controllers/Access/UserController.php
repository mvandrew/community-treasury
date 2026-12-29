<?php

namespace App\Http\Controllers\Access;

use App\Actions\Access\SuperadminAccess;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class UserController
{
    use ProfileValidationRules;

    public function index(): Response
    {
        return Inertia::render('access/users/index', [
            'users' => User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'is_enabled']),
        ]);
    }

    public function edit(int $user): Response
    {
        $target = User::query()->findOrFail($user);
        $groups = DB::table('access_groups')->orderByDesc('system_code')->orderBy('name')->get(['id', 'name']);
        $selected = DB::table('access_group_members')->where('user_id', $user)->pluck('group_id');

        return Inertia::render('access/users/form', [
            'account' => $target->only(['id', 'name', 'email', 'is_enabled']),
            'groups' => $groups,
            'selected' => $selected,
        ]);
    }

    public function update(Request $request, int $user, SuperadminAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'name' => $this->nameRules(),
            'is_enabled' => ['required', 'boolean'],
            'groups' => ['present', 'array', 'list'],
            'groups.*' => ['integer', 'min:1', 'distinct'],
            'email' => ['missing'],
            'password' => ['missing'],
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
