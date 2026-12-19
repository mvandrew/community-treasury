<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('new accounts have no groups and memberships and group names are unique', function () {
    $user = User::factory()->create();
    expect(DB::table('access_group_members')->where('user_id', $user->id)->exists())->toBeFalse();

    $first = DB::table('access_groups')->insertGetId(['name' => 'Office']);
    $second = DB::table('access_groups')->insertGetId(['name' => 'Cashiers']);
    $membership = ['user_id' => $user->id, 'group_id' => $first];
    DB::table('access_group_members')->insert($membership);
    DB::table('access_group_members')->insert(['user_id' => $user->id, 'group_id' => $second]);

    expect(fn () => DB::table('access_group_members')->insert($membership))->toThrow(QueryException::class)
        ->and(fn () => DB::table('access_group_members')->insert(['user_id' => $user->id, 'group_id' => 999999]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('access_groups')->insert(['name' => 'Office']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('access_groups')->insert(['name' => '   ']))->toThrow(QueryException::class);
});

test('the only system group code is exact and unique', function () {
    foreach (['SUPERADMIN', 'superadmin ', 'unknown'] as $code) {
        expect(fn () => DB::table('access_groups')->insert(['name' => 'Other', 'system_code' => $code]))->toThrow(QueryException::class);
    }

    DB::table('access_groups')->insert(['name' => 'Administration', 'system_code' => 'superadmin']);
    expect(fn () => DB::table('access_groups')->insert(['name' => 'Other', 'system_code' => 'superadmin']))
        ->toThrow(QueryException::class);
});

test('permissions require unique exact section codes and allowed levels', function () {
    $group = DB::table('access_groups')->insertGetId(['name' => 'Office']);

    foreach (['statement', 'reports', 'parcels', 'contributions', 'payments', 'cash', 'funds', 'forecast', 'opening', 'periods'] as $section) {
        DB::table('access_group_permissions')->insert([
            'group_id' => $group,
            'section_code' => $section,
            'level' => in_array($section, ['statement', 'reports'], true) ? 1 : 2,
        ]);
    }

    expect(DB::table('access_group_permissions')->where('group_id', $group)->count())->toBe(10);

    $other = DB::table('access_groups')->insertGetId(['name' => 'Other']);
    foreach ([[$group, 'payments', 1], [$other, 'statement', 2], [$other, 'reports', 2], [$other, 'payments', 0], [$other, 'payments', 3], [$other, 'PAYMENTS', 1], [$other, 'payments ', 1], [$other, 'unknown', 1]] as [$groupId, $section, $level]) {
        expect(fn () => DB::table('access_group_permissions')->insert([
            'group_id' => $groupId, 'section_code' => $section, 'level' => $level,
        ]))->toThrow(QueryException::class);
    }
});

test('temporary checks permit concurrent logins but require a later expiry and unique link proof', function () {
    $user = User::factory()->create();
    $challenge = [
        'user_id' => $user->id,
        'access_version' => 1,
        'purpose' => 'login',
        'stage' => 'current_factor',
        'method' => 'totp',
        'created_at' => '2026-12-19 10:00:00.001',
        'expires_at' => '2026-12-19 10:00:00.002',
    ];

    DB::table('auth_challenges')->insert($challenge);
    DB::table('auth_challenges')->insert($challenge);

    expect(DB::table('auth_challenges')->where('user_id', $user->id)->count())->toBe(2);

    foreach (['2026-12-19 10:00:00.000', '2026-12-19 10:00:00.001'] as $expiry) {
        expect(fn () => DB::table('auth_challenges')->insert(array_replace($challenge, ['expires_at' => $expiry])))
            ->toThrow(QueryException::class);
    }

    $link = array_replace($challenge, [
        'purpose' => 'invite', 'stage' => 'link', 'method' => null, 'proof_digest' => str_repeat('x', 32),
    ]);

    DB::table('auth_challenges')->insert($link);
    expect(fn () => DB::table('auth_challenges')->insert($link))->toThrow(QueryException::class);
});

test('community settings can have only one row and a nonempty name', function () {
    $settings = DB::table('community_settings');
    expect($settings->count())->toBe(0)
        ->and(fn () => $settings->insert(['id' => 1, 'community_name' => ' ']))->toThrow(QueryException::class)
        ->and(fn () => $settings->insert(['community_name' => 'Missing identifier']))->toThrow(QueryException::class);

    $settings->insert(['id' => 1, 'community_name' => 'Community']);

    expect(fn () => $settings->insert(['id' => 1, 'community_name' => 'Other']))->toThrow(QueryException::class)
        ->and(fn () => $settings->insert(['id' => 2, 'community_name' => 'Other']))->toThrow(QueryException::class);
});
