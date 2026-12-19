<?php

use Database\Migrations\Support\SqliteCheckGrammar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/support/SqliteCheckGrammar.php';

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

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });

        $enabled = 'is_enabled IN (0, 1)';
        $passwordChange = "must_change_password IN (0, 1) AND (must_change_password = 0 OR COALESCE(TRIM(password), '') <> '')";
        $addColumns = function (Builder $schema) use ($enabled, $passwordChange): void {
            $schema->table('users', function (Blueprint $table) use ($enabled, $passwordChange) {
                $table->unsignedTinyInteger('is_enabled')->default(1)->set('sqliteCheck', $enabled);
                $table->unsignedTinyInteger('must_change_password')->default(0)->set('sqliteCheck', $passwordChange);
                $table->unsignedBigInteger('access_version')->default(1);
                // Fortify сохраняет прежний сценарий TOTP до переключения в CT-07.2.
                $table->enum('two_factor_method', ['email', 'totp'])->nullable();
                $table->unsignedBigInteger('totp_last_step')->nullable();
            });
        };

        if (DB::getDriverName() === 'sqlite') {
            SqliteCheckGrammar::apply($addColumns);

            return;
        }

        $addColumns(DB::connection()->getSchemaBuilder());
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_is_enabled_check CHECK ($enabled), ADD CONSTRAINT users_must_change_password_check CHECK ($passwordChange)");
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

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT users_is_enabled_check, DROP CONSTRAINT users_must_change_password_check');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_enabled', 'must_change_password', 'access_version', 'two_factor_method', 'totp_last_step']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->change();
        });
    }
};
