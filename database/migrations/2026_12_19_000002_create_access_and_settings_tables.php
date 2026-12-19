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
        $sqlite = DB::getDriverName() === 'sqlite';
        $systemCode = $sqlite ? 'system_code COLLATE BINARY' : 'CAST(system_code AS BINARY)';
        $sectionCode = $sqlite ? 'section_code COLLATE BINARY' : 'CAST(section_code AS BINARY)';

        $checks = [
            'access_groups' => [
                'access_groups_name_check' => "TRIM(name) <> ''",
                'access_groups_system_code_check' => "system_code IS NULL OR $systemCode = 'superadmin'",
            ],
            'access_group_permissions' => [
                'access_group_permissions_level_check' => <<<SQL
                    (level = 1 AND $sectionCode IN ('statement', 'reports'))
                    OR (level IN (1, 2) AND $sectionCode IN (
                        'parcels', 'contributions', 'payments', 'cash', 'funds', 'forecast', 'opening', 'periods'
                    ))
                    SQL,
            ],
            'auth_challenges' => ['auth_challenges_expiry_check' => 'expires_at > created_at'],
            'community_settings' => [
                'community_settings_id_check' => 'id = 1',
                'community_settings_name_check' => "TRIM(community_name) <> ''",
            ],
        ];

        if ($sqlite) {
            SqliteCheckGrammar::apply(fn (Builder $schema) => $this->createTables($schema, $checks, true));

            return;
        }

        $this->createTables(DB::connection()->getSchemaBuilder(), $checks, false);

        foreach ($checks as $table => $constraints) {
            foreach ($constraints as $name => $expression) {
                DB::statement("ALTER TABLE $table ADD CONSTRAINT $name CHECK ($expression)");
            }
        }
    }

    /** @param array<string, array<string, string>> $checks */
    private function createTables(Builder $schema, array $checks, bool $sqlite): void
    {
        $schema->create('access_groups', function (Blueprint $table) use ($checks, $sqlite) {
            $table->id();
            $table->string('name', 150)->unique($sqlite ? true : 'name')
                ->set('sqliteCheck', $checks['access_groups']['access_groups_name_check']);
            $table->string('system_code', 32)->nullable()->unique($sqlite ? true : 'system_code')
                ->set('sqliteCheck', $checks['access_groups']['access_groups_system_code_check']);
        });

        $schema->create('access_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', indexName: 'access_group_members_user_fk');
            $table->foreignId('group_id')->constrained('access_groups', indexName: 'access_group_members_group_fk');
            $table->unique(['user_id', 'group_id'], 'access_group_members_user_group_unique');
            $table->index(['group_id', 'user_id']);
        });

        $schema->create('access_group_permissions', function (Blueprint $table) use ($checks) {
            $table->id();
            $table->foreignId('group_id')->constrained('access_groups', indexName: 'access_group_permissions_group_fk');
            $table->string('section_code', 32);
            $table->unsignedTinyInteger('level')
                ->set('sqliteCheck', $checks['access_group_permissions']['access_group_permissions_level_check']);
            $table->unique(['group_id', 'section_code'], 'access_group_permissions_group_section_unique');
        });

        $schema->create('auth_challenges', function (Blueprint $table) use ($checks, $sqlite) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', indexName: 'auth_challenges_user_fk');
            $table->unsignedBigInteger('access_version');
            $table->enum('purpose', ['invite', 'reset', 'change_email', 'login', 'enable_factor', 'replace_factor', 'disable_factor']);
            $table->enum('stage', ['link', 'current_factor', 'new_factor']);
            $table->enum('method', ['email', 'totp'])->nullable();
            $table->string('new_email')->nullable();
            $table->enum('requested_method', ['email', 'totp'])->nullable();
            $table->text('pending_totp')->nullable();
            $table->binary('proof_digest', 32, fixed: true)->nullable()->unique($sqlite ? true : 'proof_digest');
            $table->binary('context_digest', 32, fixed: true)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('expires_at', 3)
                ->set('sqliteCheck', $checks['auth_challenges']['auth_challenges_expiry_check']);
            $table->dateTime('last_sent_at', 3)->nullable();
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->index(['user_id', 'purpose']);
            $table->index('expires_at');
        });

        $schema->create('community_settings', function (Blueprint $table) use ($checks, $sqlite) {
            // INTEGER PRIMARY KEY would let SQLite generate the identifier.
            $id = $sqlite ? $table->boolean('id') : $table->unsignedTinyInteger('id');
            $id->primary()->set('sqliteCheck', $checks['community_settings']['community_settings_id_check']);
            $table->string('community_name')
                ->set('sqliteCheck', $checks['community_settings']['community_settings_name_check']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_settings');
        Schema::dropIfExists('auth_challenges');
        Schema::dropIfExists('access_group_permissions');
        Schema::dropIfExists('access_group_members');
        Schema::dropIfExists('access_groups');
    }
};
