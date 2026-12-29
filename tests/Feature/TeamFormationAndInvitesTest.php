<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamFormationAndInvitesTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_team_and_receives_invite_link(): void
    {
        $manager = User::factory()->manager()->create();

        $response = $this->actingAs($manager)->post('/teams', [
            'name' => 'Alpha Engineering',
        ]);

        $team = Team::first();
        $this->assertNotNull($team);
        $this->assertSame('Alpha Engineering', $team->name);
        $this->assertSame($manager->id, $team->created_by);
        $this->assertNotEmpty($team->invite_code);

        $response->assertRedirect(route('teams.show', $team))
            ->assertSessionHas('new_invite_url', $team->inviteUrl());

        $this->assertDatabaseHas('team_members', [
            'team_id' => $team->id,
            'user_id' => $manager->id,
            'role' => 'Manager',
        ]);
    }

    public function test_member_cannot_create_team(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->get('/teams/create')->assertForbidden();
        $this->actingAs($member)->post('/teams', ['name' => 'Illegal Team'])->assertForbidden();

        $this->assertDatabaseCount('teams', 0);
    }

    public function test_member_can_join_team_via_full_invite_url_and_raw_code(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $teamA = Team::create(['name' => 'Team A', 'created_by' => $manager->id]);
        $teamB = Team::create(['name' => 'Team B', 'created_by' => $manager->id]);
        $member = User::factory()->member()->create();

        // Join via full URL
        $this->actingAs($member)
            ->post('/teams/join', ['invite_link' => $teamA->inviteUrl()])
            ->assertRedirect(route('teams.show', $teamA));

        // Join via raw invite code
        $this->actingAs($member)
            ->post('/teams/join', ['invite_link' => $teamB->invite_code])
            ->assertRedirect(route('teams.show', $teamB));

        $this->assertDatabaseHas('team_members', ['team_id' => $teamA->id, 'user_id' => $member->id, 'role' => 'Member']);
        $this->assertDatabaseHas('team_members', ['team_id' => $teamB->id, 'user_id' => $member->id, 'role' => 'Member']);

        // Duplicate join should not create duplicate membership row
        $this->actingAs($member)
            ->post('/teams/join', ['invite_link' => $teamA->inviteUrl()])
            ->assertRedirect(route('teams.show', $teamA));

        $this->assertSame(1, TeamMember::where('team_id', $teamA->id)->where('user_id', $member->id)->count());
    }

    public function test_invalid_invite_link_shows_error(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->from('/teams/join')
            ->post('/teams/join', ['invite_link' => 'http://127.0.0.1:8000/invites/NOT-A-REAL-CODE'])
            ->assertRedirect('/teams/join')
            ->assertSessionHasErrors('invite_link');

        $this->actingAs($member)
            ->get('/invites/NOT-A-REAL-CODE')
            ->assertOk()
            ->assertSee('Invalid Invite Link');
    }

    public function test_direct_invite_link_accepts_member_and_blocks_manager(): void
    {
        $owner = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Sprint Squad', 'created_by' => $owner->id]);

        $this->actingAs($otherManager)
            ->post(route('invites.accept', ['token' => $team->invite_code]))
            ->assertSessionHasErrors('invite');

        $this->actingAs($member)
            ->get(route('invites.show', ['token' => $team->invite_code]))
            ->assertOk()
            ->assertSee('Sprint Squad');

        $this->actingAs($member)
            ->post(route('invites.accept', ['token' => $team->invite_code]))
            ->assertRedirect(route('teams.show', $team));

        $this->assertDatabaseHas('team_members', ['team_id' => $team->id, 'user_id' => $member->id]);
    }

    public function test_manager_can_switch_teams_and_cannot_access_other_managers_team(): void
    {
        $managerA = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $managerB = User::factory()->manager()->create();

        $team1 = Team::create(['name' => 'Frontend Squad', 'created_by' => $managerA->id]);
        $team2 = Team::create(['name' => 'Backend Squad', 'created_by' => $managerA->id]);
        $otherTeam = Team::create(['name' => 'Secret Team', 'created_by' => $managerB->id]);

        $this->actingAs($managerA)
            ->get(route('teams.show', $team1))
            ->assertOk()
            ->assertSee('Frontend Squad')
            ->assertSee('Backend Squad');

        $this->actingAs($managerA)
            ->get(route('teams.show', $team2))
            ->assertOk()
            ->assertSee('Backend Squad');

        $this->actingAs($managerA)
            ->get(route('teams.show', $otherTeam))
            ->assertForbidden();
    }

    public function test_manager_can_assign_custom_roles_visible_to_everyone(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Arnab Sen']);

        $team = Team::create(['name' => 'CSE470 Group 7', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        $membership = TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Member']);

        // Member cannot assign roles
        $this->actingAs($member)
            ->patch(route('teams.members.role', ['team' => $team, 'member' => $membership]), ['role' => 'Teacher'])
            ->assertForbidden();

        // Manager assigns custom role
        $this->actingAs($manager)
            ->patch(route('teams.members.role', ['team' => $team, 'member' => $membership]), ['role' => 'Lead Developer'])
            ->assertRedirect();

        $this->assertDatabaseHas('team_members', [
            'id' => $membership->id,
            'role' => 'Lead Developer',
        ]);

        // Visible to members too
        $this->actingAs($member)
            ->get(route('teams.members.index', $team))
            ->assertOk()
            ->assertSee('Arnab Sen')
            ->assertSee('Lead Developer');
    }

    public function test_manager_can_rename_regenerate_invite_remove_member_and_delete_team(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Old Name', 'created_by' => $manager->id]);
        $ownerMembership = TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        $memberMembership = TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Employee']);
        $oldCode = $team->invite_code;

        // Rename
        $this->actingAs($manager)
            ->put(route('teams.update', $team), ['name' => 'New Team Name'])
            ->assertRedirect();
        $this->assertSame('New Team Name', $team->fresh()->name);

        // Regenerate invite link invalidates old link
        $this->actingAs($manager)
            ->post(route('teams.invite.regenerate', $team))
            ->assertRedirect();
        $this->assertNotSame($oldCode, $team->fresh()->invite_code);

        // Cannot remove owner
        $this->actingAs($manager)
            ->delete(route('teams.members.destroy', ['team' => $team, 'member' => $ownerMembership]))
            ->assertSessionHasErrors('member');
        $this->assertDatabaseHas('team_members', ['id' => $ownerMembership->id]);

        // Can remove member
        $this->actingAs($manager)
            ->delete(route('teams.members.destroy', ['team' => $team, 'member' => $memberMembership]))
            ->assertRedirect();
        $this->assertDatabaseMissing('team_members', ['id' => $memberMembership->id]);

        // Delete team
        $this->actingAs($manager)
            ->delete(route('teams.destroy', $team))
            ->assertRedirect(route('teams.index'));
        $this->assertDatabaseMissing('teams', ['id' => $team->id]);
    }

    public function test_member_can_leave_team_and_owner_cannot(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Project X', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Student']);

        $this->actingAs($manager)
            ->post(route('teams.leave', $team))
            ->assertForbidden();

        $this->actingAs($member)
            ->post(route('teams.leave', $team))
            ->assertRedirect(route('teams.index'));

        $this->assertDatabaseMissing('team_members', [
            'team_id' => $team->id,
            'user_id' => $member->id,
        ]);

        $this->actingAs($member)
            ->get(route('teams.show', $team))
            ->assertForbidden();
    }
}
