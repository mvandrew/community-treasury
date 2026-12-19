<?php

namespace Database\Seeders;

use App\Actions\Access\SuperadminAccess;
use App\Concerns\PasswordValidationRules;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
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
        if ($access->hasMembers()) {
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
            throw new DomainException($validator->errors()->first());
        }

        // Создаём пользователя и системную группу.
        try {
            $created = $access->initialize($name, $email, $password);
        } catch (QueryException) {
            throw new RuntimeException('Unable to create the superadmin. Check the database connection and try again.');
        }

        $command->info($created ? 'The first superadmin has been created.' : 'The system group already has a member.');
    }
}
