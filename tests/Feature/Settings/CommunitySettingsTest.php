<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->group = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['group_id' => $this->group, 'user_id' => $this->admin->id]);
    $this->withCompletedLogin($this->admin);
});

test('the first administrator saves and replaces the only community name before creating other users', function () {
    $this->assertDatabaseEmpty('community_settings');
    $this->get(route('community.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('access/community')->where('name', config('app.name')));

    foreach (['СНТ Берёза', 'СНТ «Сосны» & сад'] as $name) {
        $this->patch(route('community.update'), ['community_name' => "  $name  "])
            ->assertSessionHasNoErrors()->assertRedirect(route('community.edit'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('community_settings', 1);
        $this->assertDatabaseHas('community_settings', ['id' => 1, 'community_name' => $name]);
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('name', $name));
    }

    $this->withCompletedLogin(User::factory()->create())->get(route('appearance.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('name', 'СНТ «Сосны» & сад'));
});

test('invalid community settings leave the saved name intact', function () {
    DB::table('community_settings')->insert(['id' => 1, 'community_name' => 'Исходное название']);
    foreach (['', " \t\n ", str_repeat('Я', 256)] as $invalid) {
        $this->patchJson(route('community.update'), ['community_name' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('community_name');
    }
    $this->patchJson(route('community.update'), ['community_name' => 'Подмена', 'timezone' => 'UTC'])
        ->assertUnprocessable()->assertJsonValidationErrors('timezone');
    $this->assertDatabaseHas('community_settings', ['id' => 1, 'community_name' => 'Исходное название']);
});

test('ordinary users and former administrators cannot use direct community routes', function () {
    $this->get(route('community.edit'))->assertOk();
    DB::table('access_group_members')->where('user_id', $this->admin->id)->delete();
    $this->patchJson(route('community.update'), ['community_name' => 'Из старой вкладки'])->assertForbidden();

    $this->withCompletedLogin(User::factory()->create())->get(route('community.edit'))->assertForbidden();
    $this->patchJson(route('community.update'), ['community_name' => 'Подмена'])->assertForbidden();
    $this->assertDatabaseEmpty('community_settings');
});

test('the accounting date follows the Moscow year boundary while storage stays in UTC', function (string $utc, string $date) {
    $this->travelTo(CarbonImmutable::parse($utc.' UTC'));
    expect(config('app.timezone'))->toBe('UTC');
    $this->get(route('community.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('timezone', 'Europe/Moscow')->where('accountingDate', $date));
})->with([
    ['2026-12-31 20:59:00', '31.12.2026'],
    ['2026-12-31 21:00:00', '01.01.2027'],
]);
