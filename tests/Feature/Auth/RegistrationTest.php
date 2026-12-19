<?php

use App\Models\User;

test('public registration is unavailable', function () {
    $count = User::count();

    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'new-user@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    expect(User::count())->toBe($count);
    $this->assertGuest();
});
