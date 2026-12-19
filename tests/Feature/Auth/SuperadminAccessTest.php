<?php

use App\Actions\Access\SuperadminAccess;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperadminSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

test('only the explicit seeder creates the first superadmin', function () {
    $this->seed(DatabaseSeeder::class);
    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseEmpty('access_groups');

    $password = Str::random(24);
    $this->artisan('db:seed', ['--class' => SuperadminSeeder::class])
        ->expectsQuestion('Superadmin name', 'Председатель')
        ->expectsQuestion('Email address', '  ADMIN@example.test ')
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Confirm password', $password)
        ->expectsOutput('The first superadmin has been created.')
        ->assertSuccessful();

    $user = User::query()->sole();
    expect($user->email)->toBe('admin@example.test')
        ->and((bool) $user->getAttribute('is_enabled'))->toBeTrue()
        ->and($user->email_verified_at)->toBeNull()
        ->and(Hash::check($password, $user->getAuthPassword()))->toBeTrue();
    $this->assertDatabaseCount('access_group_members', 1);
    $this->assertDatabaseEmpty('access_group_permissions');
});

test('an existing membership prevents initialization even if the account cannot sign in', function (bool $enabled, bool $hasPassword) {
    $access = app(SuperadminAccess::class);
    $access->initialize('Администратор', 'admin@example.test', Str::random(24));
    $user = User::query()->sole();
    $user->forceFill(['is_enabled' => $enabled, 'password' => $hasPassword ? Str::random(24) : null])->save();

    $this->artisan('db:seed', ['--class' => SuperadminSeeder::class, '--no-interaction' => true])
        ->expectsOutput('The system group already has a member.')
        ->assertSuccessful();

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('access_group_members', 1);
    expect($access->initialize('Другой', 'other@example.test', Str::random(24)))->toBeFalse();
})->with([[true, true], [false, true], [true, false]]);

test('initialization leaves an ordinary account intact on an email collision', function () {
    $user = User::factory()->create(['email' => 'ordinary@example.test']);
    $access = app(SuperadminAccess::class);

    expect(fn () => $access->initialize('Другой', ' ORDINARY@example.test ', Str::random(24)))
        ->toThrow(DomainException::class, 'Учетная запись с этим адресом уже существует.');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseEmpty('access_groups');
    $this->assertDatabaseEmpty('access_group_members');

    expect($access->initialize('Администратор', 'admin@example.test', Str::random(24)))->toBeTrue();
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $user->id]);
});

test('an ordinary group is not promoted if its name matches the system group', function () {
    $id = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор']);

    expect(fn () => app(SuperadminAccess::class)->initialize('Администратор', 'admin@example.test', Str::random(24)))
        ->toThrow(DomainException::class, 'Название системной группы уже используется обычной группой.');
    $this->assertDatabaseHas('access_groups', ['id' => $id, 'system_code' => null]);
    $this->assertDatabaseEmpty('users');
});

test('removing the last working superadmin rolls back membership and activity', function () {
    $access = app(SuperadminAccess::class);
    $access->initialize('Администратор', 'admin@example.test', Str::random(24));
    $admin = User::query()->sole();
    $invited = User::factory()->create(['password' => null]);
    $access->change($admin->id, $invited->id, member: true);

    expect(fn () => $access->change($admin->id, $admin->id, member: false, enabled: false))
        ->toThrow(DomainException::class, 'Должен остаться хотя бы один активный суперадминистратор с установленным паролем.');

    $this->assertDatabaseHas('access_group_members', ['user_id' => $admin->id]);
    $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_enabled' => 1]);
});

test('removal succeeds with a working replacement and the removed author loses authority', function () {
    $access = app(SuperadminAccess::class);
    $access->initialize('Администратор', 'admin@example.test', Str::random(24));
    $first = User::query()->sole();
    $second = User::factory()->create();
    $access->change($first->id, $second->id, member: true);
    $access->change($first->id, $second->id, enabled: false);

    expect(fn () => $access->change($first->id, $first->id, member: false))
        ->toThrow(DomainException::class);
    $access->change($first->id, $second->id, enabled: true);
    $access->change($second->id, $first->id, member: false);

    expect(fn () => $access->change($first->id, $second->id, member: false))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseMissing('access_group_members', ['user_id' => $first->id]);
    $this->assertDatabaseHas('access_group_members', ['user_id' => $second->id]);
});

test('the seeder explains an insert failure without displaying SQL or connection details', function (string $message, string $expected) {
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use ($message): void {
        if (! preg_match('/^insert into ["`]users["`] /i', $sql)) {
            return;
        }

        $driver = new PDOException(str_replace('%value%', (string) $bindings[1], $message));
        throw new QueryException('connection-detail-fixture', $sql, $bindings, $driver);
    });

    $password = Str::random(24);
    $this->artisan('db:seed', ['--class' => SuperadminSeeder::class])
        ->expectsQuestion('Superadmin name', 'Председатель')
        ->expectsQuestion('Email address', 'admin@example.test')
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Confirm password', $password)
        ->expectsOutputToContain($expected)
        ->doesntExpectOutputToContain('driver-detail-fixture')
        ->doesntExpectOutputToContain('connection-detail-fixture')
        ->doesntExpectOutputToContain('fixture_database')
        ->doesntExpectOutputToContain('admin@example.test')
        ->doesntExpectOutputToContain('insert into')
        ->doesntExpectOutputToContain($password)
        ->assertFailed();

    $this->assertDatabaseEmpty('users');
    $this->assertDatabaseEmpty('access_groups');
    $this->assertDatabaseEmpty('access_group_members');
})->with([
    'missing default' => [
        "SQLSTATE[HY000]: General error: 1364 Field 'driver-detail-fixture' doesn't have a default value. Input: %value%",
        "SQLSTATE[HY000]: General error: 1364 Field [redacted] doesn't have a default value",
    ],
    'invalid string' => [
        "SQLSTATE[22007]: Invalid datetime format: 1366 Incorrect string value: '%value%' for column `fixture_database`.`users`.`email` at row 1.",
        '1366 Incorrect string value: [redacted] for column users.email at row 1.',
    ],
]);

test('the seeder reports a connection failure during the membership check before asking for input', function () {
    DB::connection()->beforeExecuting(function (string $sql): void {
        if (! str_contains(strtolower($sql), 'access_group_members')) {
            return;
        }

        throw new PDOException("SQLSTATE[HY000] [2002] Can't connect to server 'driver-detail-fixture'");
    });

    $this->artisan('db:seed', ['--class' => SuperadminSeeder::class, '--no-interaction' => true])
        ->expectsOutputToContain("SQLSTATE[HY000] [2002] Can't connect to server [redacted]")
        ->doesntExpectOutputToContain('driver-detail-fixture')
        ->assertFailed();
});
