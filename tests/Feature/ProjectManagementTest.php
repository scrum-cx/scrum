<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_multiple_projects_under_one_team_and_switch_between_them(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Alpha Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $this->actingAs($manager)
            ->post(route('teams.projects.store', $team), [
                'name' => 'Web Portal',
                'description' => 'Main customer website',
                'deadline' => '2027-01-15',
                'member_ids' => [$member->id],
            ])
            ->assertRedirect();

        $this->actingAs($manager)
            ->post(route('teams.projects.store', $team), [
                'name' => 'Mobile App',
                'description' => 'iOS and Android client',
                'member_ids' => [],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('projects', 2);

        $web = Project::where('name', 'Web Portal')->firstOrFail();
        $mobile = Project::where('name', 'Mobile App')->firstOrFail();

        // Manager sees both projects and can switch to either
        $this->actingAs($manager)
            ->get(route('teams.show', ['team' => $team, 'project' => $web->id]))
            ->assertOk()
            ->assertSee('Web Portal')
            ->assertSee('Mobile App')
            ->assertSee('Main customer website')
            ->assertSee('View Other Projects (2)');

        $this->actingAs($manager)
            ->get(route('teams.projects.show', ['team' => $team, 'project' => $mobile]))
            ->assertRedirect(route('teams.show', ['team' => $team, 'project' => $mobile->id]));

        // Member only sees the project they are assigned to (Web Portal)
        $this->actingAs($member)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee('Web Portal')
            ->assertDontSee('Mobile App')
            ->assertSee('View Other Projects (1)');

        // Member cannot open unassigned project
        $this->actingAs($member)
            ->get(route('teams.projects.show', ['team' => $team, 'project' => $mobile]))
            ->assertForbidden();
    }

    public function test_member_cannot_create_update_or_delete_projects(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Core Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Employee']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Secret Roadmap',
        ]);
        $project->members()->attach([$manager->id, $member->id]);

        $this->actingAs($member)->get(route('teams.projects.create', $team))->assertForbidden();
        $this->actingAs($member)->post(route('teams.projects.store', $team), ['name' => 'Unauthorized'])->assertForbidden();
        $this->actingAs($member)->get(route('teams.projects.settings', ['team' => $team, 'project' => $project]))->assertForbidden();
        $this->actingAs($member)->put(route('teams.projects.update', ['team' => $team, 'project' => $project]), [
            'name' => 'Hacked',
            'status' => 'active',
            'team_id' => $team->id,
        ])->assertForbidden();
        $this->actingAs($member)->delete(route('teams.projects.destroy', ['team' => $team, 'project' => $project]))->assertForbidden();

        $this->assertSame('Secret Roadmap', $project->fresh()->name);
    }

    public function test_manager_can_update_move_to_another_owned_team_and_delete_project(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $otherManager = User::factory()->manager()->create();
        $sharedMember = User::factory()->member()->create();
        $teamAOnlyMember = User::factory()->member()->create();

        $teamA = Team::create(['name' => 'Team A', 'created_by' => $manager->id]);
        $teamB = Team::create(['name' => 'Team B', 'created_by' => $manager->id]);
        $otherTeam = Team::create(['name' => 'Other Manager Team', 'created_by' => $otherManager->id]);

        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $sharedMember->id, 'role' => 'Employee']);
        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $teamAOnlyMember->id, 'role' => 'Employee']);

        TeamMember::create(['team_id' => $teamB->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $teamB->id, 'user_id' => $sharedMember->id, 'role' => 'Employee']);

        $project = Project::create([
            'team_id' => $teamA->id,
            'created_by' => $manager->id,
            'name' => 'Migration API',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $project->members()->attach([$manager->id, $sharedMember->id, $teamAOnlyMember->id]);

        // Cannot move project to another manager's team
        $this->actingAs($manager)
            ->put(route('teams.projects.update', ['team' => $teamA, 'project' => $project]), [
                'name' => 'Migration API',
                'status' => 'active',
                'team_id' => $otherTeam->id,
            ])
            ->assertSessionHasErrors('team_id');

        // Move project to Team B (prunes member not in Team B)
        $this->actingAs($manager)
            ->put(route('teams.projects.update', ['team' => $teamA, 'project' => $project]), [
                'name' => 'Migration API v2',
                'description' => 'Moved to Team B',
                'status' => Project::STATUS_COMPLETED,
                'deadline' => '2027-02-01',
                'team_id' => $teamB->id,
            ])
            ->assertRedirect(route('teams.show', ['team' => $teamB, 'project' => $project->id]));

        $project->refresh();
        $this->assertSame($teamB->id, $project->team_id);
        $this->assertSame('Migration API v2', $project->name);
        $this->assertSame(Project::STATUS_COMPLETED, $project->status);
        $this->assertTrue($project->members()->where('users.id', $sharedMember->id)->exists());
        $this->assertFalse($project->members()->where('users.id', $teamAOnlyMember->id)->exists());

        // Delete project
        $this->actingAs($manager)
            ->delete(route('teams.projects.destroy', ['team' => $teamB, 'project' => $project]))
            ->assertRedirect(route('teams.show', $teamB));

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_removing_or_leaving_team_detaches_member_from_team_projects(): void
    {
        $manager = User::factory()->manager()->create([
            'plan_tier' => User::PLAN_PLUS,
            'subscription_status' => 'active',
        ]);
        $removedMember = User::factory()->member()->create();
        $leavingMember = User::factory()->member()->create();

        $team = Team::create(['name' => 'Ops Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        $removedMembership = TeamMember::create(['team_id' => $team->id, 'user_id' => $removedMember->id, 'role' => 'Employee']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $leavingMember->id, 'role' => 'Employee']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Infra Rollout',
        ]);
        $project->members()->attach([$manager->id, $removedMember->id, $leavingMember->id]);

        $this->actingAs($manager)
            ->delete(route('teams.members.destroy', ['team' => $team, 'member' => $removedMembership]))
            ->assertRedirect();

        $this->actingAs($leavingMember)
            ->post(route('teams.leave', $team))
            ->assertRedirect(route('teams.index'));

        $this->assertFalse($project->members()->where('users.id', $removedMember->id)->exists());
        $this->assertFalse($project->members()->where('users.id', $leavingMember->id)->exists());
        $this->assertTrue($project->members()->where('users.id', $manager->id)->exists());
    }
}
