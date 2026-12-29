<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SectionAccess
{
    public const SECTIONS = [
        'statement' => ['label' => 'Ведомость', 'readOnly' => true],
        'parcels' => ['label' => 'Участки и люди', 'readOnly' => false],
        'contributions' => ['label' => 'Взносы и начисления', 'readOnly' => false],
        'payments' => ['label' => 'Платежи', 'readOnly' => false],
        'cash' => ['label' => 'Кассы и расходы', 'readOnly' => false],
        'funds' => ['label' => 'Фонды и целевые сборы', 'readOnly' => false],
        'reports' => ['label' => 'Отчеты', 'readOnly' => true],
        'forecast' => ['label' => 'Прогноз', 'readOnly' => false],
        'opening' => ['label' => 'Начальные остатки', 'readOnly' => false],
        'periods' => ['label' => 'Закрытие периода', 'readOnly' => false],
    ];

    /** @return array{superadmin: bool, sections: array<string, int>} */
    public function forUser(User $user): array
    {
        if (! $user->is_enabled || $user->must_change_password || $user->password === null) {
            return ['superadmin' => false, 'sections' => []];
        }

        $memberships = DB::table('access_group_members')
            ->join('access_groups', 'access_groups.id', '=', 'access_group_members.group_id')
            ->leftJoin('access_group_permissions', 'access_group_permissions.group_id', '=', 'access_groups.id')
            ->where('access_group_members.user_id', $user->id)
            ->get(['system_code', 'section_code', 'level']);

        $sections = [];

        foreach ($memberships as $membership) {
            if ($membership->system_code === 'superadmin') {
                return ['superadmin' => true, 'sections' => array_fill_keys(array_keys(self::SECTIONS), 2)];
            }

            if (is_string($membership->section_code)) {
                $code = $membership->section_code;
                $sections[$code] = max($sections[$code] ?? 0, (int) $membership->level);
            }
        }

        return ['superadmin' => false, 'sections' => $sections];
    }

    /** Вызывать в транзакции до изменения групп или настроек сообщества. */
    public function lockAdministrator(User $actor): void
    {
        DB::table('access_groups')->where('system_code', 'superadmin')->lockForUpdate()->first();
        $current = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless($current->access_version === $actor->access_version && ! $current->must_change_password, 403);
        Gate::forUser($current)->authorize('manage-access');
    }

    public function allows(User $user, string $section, int $level): bool
    {
        if (! in_array($level, [1, 2], true) || ! isset(self::SECTIONS[$section])) {
            return false;
        }

        return ($this->forUser($user)['sections'][$section] ?? 0) >= $level;
    }
}
