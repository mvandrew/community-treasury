<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SectionAccess
{
    private const SECTIONS = [
        'statement', 'parcels', 'contributions', 'payments', 'cash',
        'funds', 'reports', 'forecast', 'opening', 'periods',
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
                return ['superadmin' => true, 'sections' => array_fill_keys(self::SECTIONS, 2)];
            }

            if (is_string($membership->section_code)) {
                $code = $membership->section_code;
                $sections[$code] = max($sections[$code] ?? 0, (int) $membership->level);
            }
        }

        return ['superadmin' => false, 'sections' => $sections];
    }

    public function allows(User $user, string $section, int $level): bool
    {
        if (! in_array($level, [1, 2], true) || ! in_array($section, self::SECTIONS, true)) {
            return false;
        }

        return ($this->forUser($user)['sections'][$section] ?? 0) >= $level;
    }
}
