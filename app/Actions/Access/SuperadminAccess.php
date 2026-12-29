<?php

namespace App\Actions\Access;

use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final class SuperadminAccess
{
    private const SYSTEM_CODE = 'superadmin';

    public function hasMembers(): bool
    {
        return DB::table('access_group_members')
            ->join('access_groups', 'access_groups.id', '=', 'access_group_members.group_id')
            ->where('access_groups.system_code', self::SYSTEM_CODE)
            ->exists();
    }

    public function initialize(string $name, string $email, #[SensitiveParameter] string $password): bool
    {
        if (trim($password) === '') {
            throw new DomainException('Для первого суперадминистратора нужен пароль.');
        }

        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($name, $email, $password): bool {
            $groupId = $this->lockGroup(create: true);

            if ($this->members($groupId)->lockForUpdate()->first(['id']) !== null) {
                return false;
            }

            if (DB::table('users')->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()) {
                throw new DomainException('Учетная запись с этим адресом уже существует.');
            }

            try {
                $user = User::query()->create(['name' => trim($name), 'email' => $email, 'password' => $password]);
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('Учетная запись с этим адресом уже существует.');
            }

            $this->members($groupId)->insert(['group_id' => $groupId, 'user_id' => $user->id]);

            return true;
        }, attempts: 3);
    }

    /** @param list<int>|null $groups */
    public function change(
        int $actorId,
        int $userId,
        ?bool $member = null,
        ?bool $enabled = null,
        ?string $name = null,
        ?array $groups = null,
        ?int $actorVersion = null,
    ): void {
        DB::transaction(function () use ($actorId, $userId, $member, $enabled, $name, $groups, $actorVersion): void {
            $groupId = $this->lockGroup();
            $memberIds = $this->members($groupId)->lockForUpdate()->pluck('user_id')->map(fn ($id) => (int) $id);
            $users = User::query()->whereKey($memberIds->concat([$actorId, $userId])->unique()->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $actor = $users->get($actorId);
            if ($actor === null || ! $memberIds->containsStrict($actorId) || ! $this->canManage($actor)
                || ($actorVersion !== null && ($actor->access_version !== $actorVersion || $actor->must_change_password))) {
                throw new AuthorizationException('Требуются полномочия действующего суперадминистратора.');
            }

            $target = $users->get($userId) ?? throw (new ModelNotFoundException)->setModel(User::class, [$userId]);

            if ($groups !== null) {
                $member = in_array($groupId, $groups, true);
                $this->syncGroups($userId, $groupId, $groups);
            }

            if ($member === true && ! $memberIds->containsStrict($userId)) {
                $this->members($groupId)->insert(['group_id' => $groupId, 'user_id' => $userId]);
                $memberIds->push($userId);
            } elseif ($member === false) {
                $this->members($groupId)->where('user_id', $userId)->delete();
                $memberIds = $memberIds->reject(fn (int $id) => $id === $userId);
            }

            if ($name !== null) {
                $target->name = $name;
            }
            if ($enabled !== null) {
                $target->is_enabled = $enabled;
            }

            if (! $memberIds->contains(fn (int $id) => $this->canManage($users->get($id)))) {
                throw new DomainException('Сначала назначьте другого активного суперадминистратора с установленным паролем.');
            }

            if ($target->isDirty()) {
                $target->save();
                if ($target->wasChanged('is_enabled') && ! $target->is_enabled) {
                    app(SessionAccess::class)->revoke($userId);
                }
            }
        }, attempts: 3);
    }

    /** @param list<int> $groups */
    private function syncGroups(int $userId, int $systemId, array $groups): void
    {
        $selected = array_diff($groups, [$systemId]);
        $available = DB::table('access_groups')->whereNull('system_code')->whereIn('id', $selected)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        if ($available->count() !== count($selected)) {
            throw new DomainException('Проверьте список выбранных групп.');
        }

        $memberships = DB::table('access_group_members')->where('user_id', $userId)->where('group_id', '<>', $systemId);
        $current = (clone $memberships)->lockForUpdate()->pluck('group_id')->all();
        $memberships->whereIn('group_id', array_diff($current, $selected))->delete();
        foreach (array_diff($selected, $current) as $id) {
            DB::table('access_group_members')->insert(['user_id' => $userId, 'group_id' => $id]);
        }
    }

    private function lockGroup(bool $create = false): int
    {
        $group = DB::table('access_groups')->where('system_code', self::SYSTEM_CODE);
        $id = (clone $group)->lockForUpdate()->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        if (! $create) {
            throw new AuthorizationException('Системная группа не создана.');
        }

        try {
            return (int) DB::table('access_groups')->insertGetId([
                'name' => 'Суперадминистратор',
                'system_code' => self::SYSTEM_CODE,
            ]);
        } catch (UniqueConstraintViolationException) {
            $id = $group->lockForUpdate()->value('id');

            if ($id === null) {
                throw new DomainException('Название системной группы уже используется обычной группой.');
            }

            return (int) $id;
        }
    }

    private function members(int $groupId): Builder
    {
        return DB::table('access_group_members')->where('group_id', $groupId);
    }

    private function canManage(?User $user): bool
    {
        return $user !== null && (bool) $user->getAttribute('is_enabled')
            && $user->password !== null && trim($user->password) !== '';
    }
}
