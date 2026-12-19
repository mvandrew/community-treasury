<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('passkey endpoints are unavailable and existing credentials are preserved', function () {
    $user = User::factory()->create();

    DB::table('passkeys')->insert([
        'user_id' => $user->id,
        'name' => 'Test credential',
        'credential_id' => 'fixture',
        'credential' => '{}',
    ]);

    $this->get('/.well-known/passkey-endpoints')->assertNotFound();
    $this->get('/passkeys/login/options')->assertNotFound();
    $this->post('/passkeys/login')->assertNotFound();
    $this->assertGuest();

    $this->withCompletedLogin($user);
    $this->get('/passkeys/confirm/options')->assertNotFound();
    $this->post('/passkeys/confirm')
        ->assertNotFound()
        ->assertSessionMissing('auth.password_confirmed_at');
    $this->get('/user/passkeys/options')->assertNotFound();
    $this->post('/user/passkeys')->assertNotFound();
    $this->delete('/user/passkeys/1')->assertNotFound();

    $this->assertDatabaseCount('passkeys', 1);
    $this->assertDatabaseHas('passkeys', [
        'user_id' => $user->id,
        'credential_id' => 'fixture',
    ]);
});
