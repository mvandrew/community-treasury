<?php

use App\Actions\Access\SectionAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function systemGroupMember(): User
{
    $user = User::factory()->create();
    $group = DB::table('access_groups')->insertGetId(['name' => 'Суперадминистратор', 'system_code' => 'superadmin']);
    DB::table('access_group_members')->insert(['group_id' => $group, 'user_id' => $user->id]);

    return $user;
}

test('the superadmin can create and edit a group with affected users and replace permissions', function () {
    $actor = systemGroupMember();
    $this->withCompletedLogin($actor)->get(route('access.groups.create'))
        ->assertInertia(fn (Assert $page) => $page->component('access/groups/form')
            ->has('sections', 10)->where('sections.statement.readOnly', true)->where('sections.reports.readOnly', true));

    $this->post(route('access.groups.store'), [
        'name' => 'Прием платежей', 'permissions' => ['payments' => 2, 'statement' => 1, 'reports' => 0],
    ])->assertSessionHasNoErrors();

    $id = (int) DB::table('access_groups')->where('name', 'Прием платежей')->value('id');
    $member = User::factory()->create();
    DB::table('access_group_members')->insert(['group_id' => $id, 'user_id' => $member->id]);

    $this->get(route('access.groups.index'))->assertInertia(fn (Assert $page) => $page
        ->component('access/groups/index')->where('groups.1.memberCount', 1));
    $this->get(route('access.groups.edit', $id))->assertInertia(fn (Assert $page) => $page
        ->where('group.members.0.name', $member->name)->missing('group.members.0.email')
        ->where('group.permissions.payments', 2)->missing('group.permissions.reports'));

    $this->patch(route('access.groups.update', $id), [
        'name' => 'Просмотр', 'permissions' => ['statement' => 1, 'payments' => 0],
    ])->assertRedirect(route('access.groups.edit', $id));

    $this->assertDatabaseHas('access_groups', ['id' => $id, 'name' => 'Просмотр']);
    $this->assertDatabaseMissing('access_group_permissions', ['group_id' => $id, 'section_code' => 'payments']);
    $this->assertDatabaseHas('access_group_members', ['group_id' => $id, 'user_id' => $member->id]);
    $this->withCompletedLogin($member)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.access.sections.statement', 1)->missing('auth.access.sections.payments'));
});

test('direct requests cannot assign editing to read-only sections or create system groups', function () {
    $actor = systemGroupMember();

    $this->withCompletedLogin($actor)->postJson(route('access.groups.store'), [
        'name' => 'Недопустимая', 'system_code' => null, 'permissions' => ['reports' => 2, 'statement' => 2, 'users' => 2],
    ])->assertUnprocessable()->assertJsonValidationErrors(['system_code', 'permissions', 'permissions.reports', 'permissions.statement']);

    $this->assertDatabaseCount('access_groups', 1);
    $this->assertDatabaseEmpty('access_group_permissions');
});

test('a duplicate name or invalid level leaves a group unchanged', function () {
    $actor = systemGroupMember();
    $id = DB::table('access_groups')->insertGetId(['name' => 'Обычная группа']);
    DB::table('access_group_permissions')->insert(['group_id' => $id, 'section_code' => 'cash', 'level' => 1]);

    $this->withCompletedLogin($actor)->patchJson(route('access.groups.update', $id), [
        'name' => 'Суперадминистратор', 'permissions' => ['cash' => 2],
    ])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->patchJson(route('access.groups.update', $id), [
        'name' => 'Новое название', 'permissions' => ['cash' => 3],
    ])->assertUnprocessable()->assertJsonValidationErrors('permissions.cash');

    $this->assertDatabaseHas('access_groups', ['id' => $id, 'name' => 'Обычная группа']);
    $this->assertDatabaseHas('access_group_permissions', ['group_id' => $id, 'section_code' => 'cash', 'level' => 1]);
});

test('the system group can be viewed but cannot be changed or deleted', function () {
    $actor = systemGroupMember();
    $id = DB::table('access_groups')->value('id');

    $this->withCompletedLogin($actor)->get(route('access.groups.edit', $id))
        ->assertInertia(fn (Assert $page) => $page->where('group.system', true)->where('group.members.0.id', $actor->id));
    $this->patchJson(route('access.groups.update', $id), ['name' => 'Другая', 'permissions' => []])->assertForbidden();
    $this->deleteJson(route('access.groups.update', $id))->assertMethodNotAllowed();

    $this->assertDatabaseHas('access_groups', ['id' => $id, 'system_code' => 'superadmin', 'name' => 'Суперадминистратор']);
    $this->assertDatabaseEmpty('access_group_permissions');
});

test('a guest and an ordinary member cannot administer groups even with every section available', function () {
    $id = DB::table('access_groups')->insertGetId(['name' => 'Все разделы']);
    $user = User::factory()->create();
    DB::table('access_group_members')->insert(['group_id' => $id, 'user_id' => $user->id]);
    foreach (SectionAccess::SECTIONS as $code => $section) {
        DB::table('access_group_permissions')->insert(['group_id' => $id, 'section_code' => $code, 'level' => $section['readOnly'] ? 1 : 2]);
    }

    $this->get(route('access.groups.index'))->assertRedirect(route('login'));

    $this->withCompletedLogin($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.access.superadmin', false)->has('auth.access.sections', 10));
    $this->get(route('access.groups.index'))->assertForbidden();
    $this->get(route('access.groups.create'))->assertForbidden();
    $this->get(route('access.groups.edit', $id))->assertForbidden();
    $this->postJson(route('access.groups.store'), [])->assertForbidden();
    $this->patchJson(route('access.groups.update', $id), [])->assertForbidden();
});
