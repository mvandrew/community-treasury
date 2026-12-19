<?php

namespace Database\Seeders;

use App\Actions\Access\SuperadminAccess;
use App\Concerns\PasswordValidationRules;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

final class SuperadminSeeder extends Seeder
{
    use PasswordValidationRules;

    public function run(SuperadminAccess $access): void
    {
        $command = $this->command ?? throw new RuntimeException('Запустите SuperadminSeeder из Artisan.');

        if ($access->hasMembers()) {
            $command->info('В системной группе уже есть участник.');

            return;
        }

        $name = trim((string) $command->ask('Имя суперадминистратора'));
        $email = mb_strtolower(trim((string) $command->ask('Адрес электронной почты')));
        $password = (string) $command->secret('Пароль', false);
        $confirmation = (string) $command->secret('Повторите пароль', false);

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

        try {
            $created = $access->initialize($name, $email, $password);
        } catch (QueryException) {
            throw new RuntimeException('Не удалось создать суперадминистратора. Проверьте подключение и повторите запуск.');
        }

        $command->info($created ? 'Первый суперадминистратор создан.' : 'В системной группе уже есть участник.');
    }
}
