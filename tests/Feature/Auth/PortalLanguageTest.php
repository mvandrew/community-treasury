<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

test('the portal declares Russian with a different browser language', function () {
    $this->withHeader('Accept-Language', 'en-US')
        ->get(route('login'))
        ->assertOk()
        ->assertSee('<html lang="ru"', escape: false);

    $this->get('/missing-page')
        ->assertNotFound()
        ->assertSee('<html lang="ru"', escape: false)
        ->assertSee('Страница не найдена');
});

test('login and standard validation return Russian messages', function () {
    $this->withHeader('Accept-Language', 'en-US')
        ->postJson(route('login.store'), ['email' => 'example@example.test', 'password' => 'invalid-password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Неверный адрес электронной почты или пароль.');

    $this->postJson(route('login.store'), [])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Заполните поле «Электронная почта».')
        ->assertJsonPath('errors.password.0', 'Заполните поле «Пароль».')
        ->assertJsonPath('message', 'Заполните поле «Электронная почта». (и ещё 1 ошибка)');
});

test('a verification notification uses Russian subject, action and template', function () {
    $user = User::factory()->unverified()->create();
    $message = (new VerifyEmail)->toMail($user);

    expect($message->subject)->toBe('Подтвердите адрес электронной почты')
        ->and($message->actionText)->toBe('Подтвердить адрес');

    $html = (string) $message->render();
    expect(str_contains($html, 'lang="ru"'))->toBeTrue()
        ->and(str_contains($html, 'Здравствуйте!'))->toBeTrue()
        ->and(str_contains($html, 'Все права защищены.'))->toBeTrue()
        ->and(str_contains($html, 'скопируйте ссылку ниже'))->toBeTrue();
});
