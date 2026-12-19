<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

test('an account awaiting a password has the default access state and cannot sign in', function () {
    $user = User::factory()->create(['password' => null]);
    $record = DB::table('users')->where('id', $user->id)->first();

    expect($record->password)->toBeNull()
        ->and((int) $record->is_enabled)->toBe(1)
        ->and((int) $record->must_change_password)->toBe(0)
        ->and((int) $record->access_version)->toBe(1)
        ->and($record->two_factor_method)->toBeNull()
        ->and($record->totp_last_step)->toBeNull();

    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->assertGuest();
});

test('the database rejects contradictory access flags', function (array $attributes) {
    $user = User::factory()->create(['password' => null]);

    expect(fn () => DB::table('users')->where('id', $user->id)->update($attributes))
        ->toThrow(QueryException::class);
})->with([
    'invalid activity' => [['is_enabled' => 2]],
    'invalid password flag' => [['must_change_password' => 2]],
    'required password change without a password' => [['must_change_password' => 1]],
]);

test('multiple database sessions can belong to one user', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        ['id' => 'browser-one', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'browser-two', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
    ]);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(2);
});

test('Fortify can still set up and disable TOTP on the extended schema', function () {
    $user = User::factory()->create();
    $this->withCompletedLogin($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->postJson(route('two-factor.enable'))->assertOk();
    $user->refresh();
    expect($user->two_factor_secret !== null)->toBeTrue()
        ->and($user->two_factor_confirmed_at)->toBeNull();

    $totp = new Google2FA;
    $this->postJson(route('two-factor.confirm'), [
        'code' => $totp->getCurrentOtp(decrypt($user->two_factor_secret)),
    ])->assertOk();
    expect($user->refresh()->two_factor_confirmed_at !== null)->toBeTrue();

    $this->deleteJson(route('two-factor.disable'))->assertOk();
    $user->refresh();
    expect($user->two_factor_secret === null)->toBeTrue()
        ->and($user->two_factor_confirmed_at)->toBeNull();
});
