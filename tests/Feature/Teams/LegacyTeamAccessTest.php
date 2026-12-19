<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

test('a legacy owner signs in without exposing or changing the old team context', function () {
    $team = Team::factory()->create();
    $owner = User::factory()->create(['current_team_id' => $team->id]);
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => $owner->email,
        'invited_by' => $owner->id,
    ]);

    $this->post(route('login.store'), [
        'email' => $owner->email,
        'password' => 'password',
        'remember' => 'on',
    ])->assertRedirect(route('profile.edit'))
        ->assertCookie(Auth::guard()->getRecallerName());

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->where('auth.user.id', $owner->id)
            ->missing('auth.user.current_team_id')
            ->missing('currentTeam')
            ->missing('teams')
            ->missing('pendingInvitations'),
        );

    expect($owner->refresh()->current_team_id)->toBe($team->id);
    $this->assertDatabaseCount('teams', 1);
    $this->assertDatabaseCount('team_members', 1);
    $this->assertModelExists($invitation);

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();
});

test('old team and invitation routes are unavailable and leave historical data intact', function () {
    $team = Team::factory()->create();
    $owner = User::factory()->create(['current_team_id' => $team->id]);
    $invitee = User::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => $invitee->email,
        'invited_by' => $owner->id,
    ]);

    $accept = "/invitations/{$invitation->code}/accept";
    $decline = "/invitations/{$invitation->code}/decline";
    $oldDashboard = "/{$team->slug}/dashboard";
    $teamUrl = "/settings/teams/{$team->slug}";

    $this->get($accept)->assertNotFound();
    $this->get($oldDashboard)->assertNotFound();

    $this->withCompletedLogin($invitee)->get($accept)->assertNotFound();
    $this->delete($decline)->assertNotFound();

    $this->withCompletedLogin($owner)->get($oldDashboard)->assertNotFound();
    $this->get('/settings/teams')->assertNotFound();
    $this->post('/settings/teams')->assertNotFound();
    $this->get($teamUrl)->assertNotFound();
    $this->patch($teamUrl)->assertNotFound();
    $this->delete($teamUrl)->assertNotFound();
    $this->post("$teamUrl/switch")->assertNotFound();
    $this->delete("$teamUrl/leave")->assertNotFound();
    $this->patch("$teamUrl/members/{$owner->id}")->assertNotFound();
    $this->delete("$teamUrl/members/{$owner->id}")->assertNotFound();
    $this->post("$teamUrl/invitations")->assertNotFound();
    $this->delete("$teamUrl/invitations/{$invitation->code}")->assertNotFound();

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('teams', 1);
    $this->assertDatabaseCount('team_members', 1);
    $this->assertDatabaseCount('team_invitations', 1);
    $this->assertDatabaseHas('team_invitations', ['id' => $invitation->id, 'accepted_at' => null]);
    expect($owner->refresh()->current_team_id)->toBe($team->id)
        ->and($invitee->refresh()->current_team_id)->toBeNull();
});
