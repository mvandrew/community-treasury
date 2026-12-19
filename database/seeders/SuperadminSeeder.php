<?php

namespace Database\Seeders;

use App\Actions\Access\SuperadminAccess;
use App\Concerns\PasswordValidationRules;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use PDOException;
use RuntimeException;

/** Создаёт первого суперадминистратора через интерактивный запуск Artisan. */
final class SuperadminSeeder extends Seeder
{
    use PasswordValidationRules;

    /** Запрашивает учётные данные и инициализирует доступ суперадминистратора. */
    public function run(SuperadminAccess $access): void
    {
        // Сидер требует консольный ввод и вывод Artisan.
        $command = $this->command ?? throw new RuntimeException('SuperadminSeeder must be run from Artisan.');

        // Участник системной группы исключает повторную инициализацию.
        try {
            $hasMembers = $access->hasMembers();
        } catch (PDOException $error) {
            $command->fail($this->databaseMessage($error));
        }

        if ($hasMembers) {
            $command->info('The system group already has a member.');

            return;
        }

        // Получаем учётные данные и нормализуем имя и email.
        $name = trim((string) $command->ask('Superadmin name'));
        $email = mb_strtolower(trim((string) $command->ask('Email address')));
        $password = (string) $command->secret('Password', false);
        $confirmation = (string) $command->secret('Confirm password', false);

        // Проверяем данные до создания записей.
        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => $this->passwordRules(),
            ]
        );

        if ($validator->fails()) {
            $command->fail($validator->errors()->first());
        }

        // Создаём пользователя и системную группу.
        try {
            $created = $access->initialize($name, $email, $password);
        } catch (DomainException $error) {
            $command->fail($error->getMessage());
        } catch (PDOException $error) {
            $command->fail($this->databaseMessage($error));
        }

        $command->info($created ? 'The first superadmin has been created.' : 'The system group already has a member.');
    }

    private function databaseMessage(PDOException $error): string
    {
        $driver = $error instanceof QueryException ? $error->getPrevious() : $error;
        if (! $driver instanceof PDOException) {
            return 'The database operation failed.';
        }

        // PDO may include values or connection details even without Laravel's SQL suffix.
        $message = strtok($driver->getMessage(), "\r\n") ?: '';
        if ($error instanceof QueryException) {
            $values = array_filter($error->getBindings(), fn ($value) => is_string($value) && $value !== '');
            $message = strtr($message, array_fill_keys($values, '[redacted]'));
        }

        // Keep only application table and column names from MariaDB's qualified column path.
        $message = preg_replace(
            '/(\bfor column )`[^`]+`\.`(access_groups|access_group_members|users)`\.`([a-z_]+)`( at row \d+\.?$)/i',
            '$1$2.$3$4',
            $message,
        ) ?? '';

        $message = preg_replace(
            <<<'REGEX'
                ~(?<![[:alnum:]])(['"`])(?:\\.|(?!\1)[^\\])*(?:\1|$)|\b(?:connection|dsn|host|dbname|username|password|pwd|token|secret|sql)\s*[:=].*|\b(?:mysql|mariadb|pgsql|sqlsrv|sqlite):\S.*|\b[a-z][a-z0-9+.-]*://.*~i
                REGEX,
            '[redacted]',
            $message,
        );

        return trim($message ?? '') ?: 'The database operation failed.';
    }
}
