<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $normalizedEmail = DB::raw('LOWER(TRIM(email))');
        $duplicateEmails = DB::table('users')->select($normalizedEmail)
            ->groupBy($normalizedEmail)->havingRaw('COUNT(*) > 1');
        $conflictingUsers = DB::table('users')->whereIn($normalizedEmail, $duplicateEmails)
            ->orderBy('id')->pluck('id');

        if ($conflictingUsers->isNotEmpty()) {
            throw new RuntimeException('Обновление остановлено. После нормализации совпадают адреса для users.id: '.$conflictingUsers->implode(', '));
        }

        $invalidFactors = DB::table('users')
            ->whereRaw("COALESCE(TRIM(two_factor_secret), '') = ''")
            ->where(fn ($query) => $query->whereNotNull('two_factor_confirmed_at')
                ->orWhereNotNull('two_factor_recovery_codes')
                ->orWhereNotNull('two_factor_secret'))
            ->pluck('id');

        if ($invalidFactors->isNotEmpty()) {
            throw new RuntimeException('Обновление остановлено. Проверьте прежнюю настройку 2FA для users.id: '.$invalidFactors->implode(', '));
        }

        // Fortify продолжает записывать незавершенный TOTP до переключения в CT-07.2.
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->string('password')->nullable()->change();
            });

            DB::statement('ALTER TABLE users ADD COLUMN is_enabled INTEGER NOT NULL DEFAULT 1 CHECK (is_enabled IN (0, 1))');
            DB::statement('ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0, 1) AND (must_change_password = 0 OR COALESCE(TRIM(password), \'\') <> \'\'))');

            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('access_version')->default(1);
                $table->enum('two_factor_method', ['email', 'totp'])->nullable();
                $table->unsignedBigInteger('totp_last_step')->nullable();
            });

            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE users
                MODIFY COLUMN password VARCHAR(255) NULL,
                ADD COLUMN is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,
                ADD COLUMN must_change_password TINYINT UNSIGNED NOT NULL DEFAULT 0,
                ADD COLUMN access_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
                ADD COLUMN two_factor_method ENUM('email', 'totp') NULL,
                ADD COLUMN totp_last_step BIGINT UNSIGNED NULL,
                ADD CONSTRAINT users_is_enabled_check CHECK (is_enabled IN (0, 1)),
                ADD CONSTRAINT users_must_change_password_check CHECK (
                    must_change_password IN (0, 1)
                    AND (must_change_password = 0 OR COALESCE(TRIM(password), '') <> '')
                )
            SQL);
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('password')->exists()) {
            throw new RuntimeException('Откат остановлен. Прежняя схема требует пароль у каждой учетной записи.');
        }

        if (DB::table('users')->where('is_enabled', '<>', 1)
            ->orWhere('must_change_password', '<>', 0)
            ->orWhere('access_version', '<>', 1)
            ->orWhereNotNull('two_factor_method')
            ->orWhereNotNull('totp_last_step')->exists()) {
            throw new RuntimeException('Откат остановлен. Прежняя схема не сохраняет текущие параметры доступа.');
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['is_enabled', 'must_change_password', 'access_version', 'two_factor_method', 'totp_last_step']);
            });

            Schema::table('users', function (Blueprint $table) {
                $table->string('password')->change();
            });

            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE users
                DROP CONSTRAINT users_is_enabled_check,
                DROP CONSTRAINT users_must_change_password_check,
                DROP COLUMN is_enabled,
                DROP COLUMN must_change_password,
                DROP COLUMN access_version,
                DROP COLUMN two_factor_method,
                DROP COLUMN totp_last_step,
                MODIFY COLUMN password VARCHAR(255) NOT NULL
            SQL);
    }
};
