<?php

namespace App\Http\Controllers\Access;

use App\Actions\Access\SectionAccess;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class GroupController
{
    public function index(): Response
    {
        $groups = DB::table('access_groups')
            ->leftJoin('access_group_members', 'access_group_members.group_id', '=', 'access_groups.id')
            ->select(['access_groups.id', 'access_groups.name', 'access_groups.system_code'])
            ->selectRaw('COUNT(access_group_members.id) AS member_count')
            ->groupBy('access_groups.id', 'access_groups.name', 'access_groups.system_code')
            ->orderByDesc('access_groups.system_code')->orderBy('access_groups.name')->get()
            ->map(fn ($group) => [
                'id' => $group->id,
                'name' => $group->name,
                'system' => $group->system_code !== null,
                'memberCount' => (int) $group->member_count,
            ]);

        return Inertia::render('access/groups/index', ['groups' => $groups]);
    }

    public function create(): Response
    {
        return Inertia::render('access/groups/form', ['group' => null, 'sections' => SectionAccess::SECTIONS]);
    }

    public function edit(int $group): Response
    {
        $record = DB::table('access_groups')->where('id', $group)->first();
        abort_if($record === null, 404);

        $members = DB::table('access_group_members')
            ->join('users', 'users.id', '=', 'access_group_members.user_id')
            ->where('access_group_members.group_id', $group)
            ->orderBy('users.name')->orderBy('users.id')->get(['users.id', 'users.name']);

        return Inertia::render('access/groups/form', [
            'group' => [
                'id' => $record->id,
                'name' => $record->name,
                'system' => $record->system_code !== null,
                'members' => $members,
                'permissions' => DB::table('access_group_permissions')->where('group_id', $group)
                    ->pluck('level', 'section_code')->map(fn ($level) => (int) $level)->all(),
            ],
            'sections' => SectionAccess::SECTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->save($request);

        return to_route('access.groups.edit', $id);
    }

    public function update(Request $request, int $group): RedirectResponse
    {
        $this->save($request, $group);

        return to_route('access.groups.edit', $group);
    }

    private function save(Request $request, ?int $group = null): int
    {
        try {
            return DB::transaction(function () use ($request, $group): int {
                DB::table('access_groups')->where('system_code', 'superadmin')->lockForUpdate()->first();
                $current = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($current->access_version === $request->user()->access_version, 403);
                Gate::forUser($current)->authorize('manage-access');

                $groups = DB::table('access_groups');
                if ($group !== null) {
                    $record = (clone $groups)->where('id', $group)->lockForUpdate()->first();
                    abort_if($record === null, 404);
                    abort_if($record->system_code !== null, 403);
                }

                $uniqueName = Rule::unique('access_groups', 'name');
                if ($group !== null) {
                    $uniqueName->ignore($group);
                }

                $rules = [
                    'name' => ['required', 'string', 'max:150', $uniqueName],
                    'system_code' => ['missing'],
                    'is_enabled' => ['missing'],
                    'permissions' => ['present', 'array:'.implode(',', array_keys(SectionAccess::SECTIONS))],
                ];

                foreach (SectionAccess::SECTIONS as $code => $section) {
                    $rules['permissions.'.$code] = ['sometimes', 'required', 'integer', Rule::in($section['readOnly'] ? [0, 1] : [0, 1, 2])];
                }

                $data = $request->validate($rules, [
                    'name.required' => 'Укажите название группы.',
                    'name.max' => 'Название группы должно содержать не более 150 символов.',
                    'name.unique' => 'Группа с таким названием уже существует.',
                    'permissions.array' => 'Проверьте список разделов.',
                    'permissions.*.in' => 'Для этого раздела выбран недопустимый уровень.',
                ]);
                if ($group === null) {
                    $group = (int) $groups->insertGetId(['name' => $data['name']]);
                } else {
                    $groups->where('id', $group)->update(['name' => $data['name']]);
                }

                $permissions = DB::table('access_group_permissions');
                $permissions->where('group_id', $group)->delete();
                $rows = [];
                foreach ($data['permissions'] as $code => $level) {
                    if ((int) $level > 0) {
                        $rows[] = ['group_id' => $group, 'section_code' => $code, 'level' => $level];
                    }
                }
                if ($rows !== []) {
                    $permissions->insert($rows);
                }

                return $group;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Группа с таким названием уже существует.']);
        }
    }
}
