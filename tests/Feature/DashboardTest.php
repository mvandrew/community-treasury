<?php

use App\Models\User;

test('dashboard requires authentication', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('dashboard temporarily opens the profile', function () {
    $this->withCompletedLogin(User::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('profile.edit'));
});

test('login preserves an available destination requested by a guest', function () {
    $user = User::factory()->create();

    $this->get(route('appearance.edit'))->assertRedirect(route('login'));
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('appearance.edit'));
});
