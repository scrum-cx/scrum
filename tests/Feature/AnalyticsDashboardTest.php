<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_sees_team_health_inactive_alerts_and_project_risks(): void
    {
        $manager = User::factory()->manager()->create();
        $activeMember = User::factory()->member()->create(['name' => 'Active Alice']);
        $inactiveMember = User::factory()->member()->create(['name' => 'Idle Bob']);

        $team = Team::create(['name' => 'Alpha Ops', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $activeMember->id, 'role' => 'Developer', 'joined_at' => now()->subDays(5)]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $inactiveMember->id, 'role' => 'Designer', 'joined_at' => now()->subDays(12)]);

        $overdueProject = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Late Release',
            'status' => Project::STATUS_ACTIVE,
            'deadline' => now()->subDays(3)->toDateString(),
        ]);
        $overdueProject->members()->attach([$manager->id, $activeMember->id]);

        // Manager teams page links directly to analytics dashboard
        $this->actingAs($manager)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee(route('teams.analytics.index', $team));

        // Team health analytics renders alerts, members, projects, and exports
        $this->actingAs($manager)
            ->get(route('teams.analytics.index', $team))
            ->assertOk()
            ->assertSee('Team Health &amp; Monitoring', false)
            ->assertSee('Active Alice')
            ->assertSee('Idle Bob')
            ->assertSee('Joined 12 days ago with no assigned projects')
            ->assertSee('Late Release')
            ->assertSee('Overdue')
            ->assertSee('Open in Google Sheets')
            ->assertSee('Export CSV')
            ->assertSee('Print / Save as PDF')
            ->assertSee('Company-Wide Overview');
    }

    public function test_manager_sees_company_wide_analytics_isolated_to_owned_teams(): void
    {
        $manager = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Shared Sam']);

        $teamA = Team::create(['name' => 'Team One', 'created_by' => $manager->id]);
        $teamB = Team::create(['name' => 'Team Two', 'created_by' => $manager->id]);
        $otherTeam = Team::create(['name' => 'Competitor Team', 'created_by' => $otherManager->id]);

        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $member->id, 'role' => 'Employee', 'joined_at' => now()->subDays(10)]);
        TeamMember::create(['team_id' => $teamB->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $otherTeam->id, 'user_id' => $otherManager->id, 'role' => 'Manager']);

        $projectA = Project::create([
            'team_id' => $teamA->id,
            'created_by' => $manager->id,
            'name' => 'Alpha Launch',
            'status' => Project::STATUS_ACTIVE,
            'deadline' => now()->addDays(3)->toDateString(),
        ]);
        $projectA->members()->attach([$manager->id]);

        Project::create([
            'team_id' => $otherTeam->id,
            'created_by' => $otherManager->id,
            'name' => 'Hidden Project',
            'status' => Project::STATUS_ACTIVE,
        ]);

        $this->actingAs($manager)
            ->get(route('analytics.company'))
            ->assertOk()
            ->assertSee('Company-Wide Project &amp; Team Health', false)
            ->assertSee('Team One')
            ->assertSee('Team Two')
            ->assertSee('Alpha Launch')
            ->assertSee('Due Soon')
            ->assertSee('Shared Sam')
            ->assertDontSee('Competitor Team')
            ->assertDontSee('Hidden Project');
    }

    public function test_member_sees_personal_analytics_only_and_cannot_access_company_analytics(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Member Maya']);

        $team = Team::create(['name' => 'Core Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $assigned = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Assigned App',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $assigned->members()->attach([$manager->id, $member->id]);

        Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Manager Only Project',
            'status' => Project::STATUS_ACTIVE,
        ]);

        $this->actingAs($member)
            ->get(route('teams.analytics.index', $team))
            ->assertOk()
            ->assertSee('My Tasks, Deadlines &amp; Contribution', false)
            ->assertSee('Assigned App')
            ->assertDontSee('Manager Only Project')
            ->assertDontSee('Company-Wide Overview');

        $this->actingAs($member)->get(route('analytics.company'))->assertForbidden();
        $this->actingAs($member)->get(route('analytics.company.export.csv'))->assertForbidden();
        $this->actingAs($member)->get(route('analytics.company.print'))->assertForbidden();
    }

    public function test_unauthorized_users_cannot_view_other_teams_analytics(): void
    {
        $owner = User::factory()->manager()->create();
        $strangerManager = User::factory()->manager()->create();
        $strangerMember = User::factory()->member()->create();

        $team = Team::create(['name' => 'Private Team', 'created_by' => $owner->id]);

        $this->actingAs($strangerManager)->get(route('teams.analytics.index', $team))->assertForbidden();
        $this->actingAs($strangerManager)->get(route('teams.analytics.export.csv', $team))->assertForbidden();
        $this->actingAs($strangerManager)->get(route('teams.analytics.print', $team))->assertForbidden();

        $this->actingAs($strangerMember)->get(route('teams.analytics.index', $team))->assertForbidden();
        $this->actingAs($strangerMember)->get(route('teams.analytics.export.csv', $team))->assertForbidden();
        $this->actingAs($strangerMember)->get(route('teams.analytics.print', $team))->assertForbidden();
    }

    public function test_csv_and_print_exports_work_for_team_company_and_member_scopes(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Export Eve']);

        $team = Team::create(['name' => 'Analytics Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'QA']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Dashboard v1',
            'status' => Project::STATUS_COMPLETED,
        ]);
        $project->members()->attach([$manager->id, $member->id]);

        // Team CSV
        $teamCsv = $this->actingAs($manager)->get(route('teams.analytics.export.csv', $team));
        $teamCsv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $teamBody = $teamCsv->streamedContent();
        $this->assertStringContainsString('Scrum Team Analytics Report', $teamBody);
        $this->assertStringContainsString('Export Eve', $teamBody);
        $this->assertStringContainsString('Dashboard v1', $teamBody);

        // Company CSV
        $companyCsv = $this->actingAs($manager)->get(route('analytics.company.export.csv'));
        $companyCsv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Scrum Company-Wide Admin Analytics Report', $companyCsv->streamedContent());

        // Member CSV
        $memberCsv = $this->actingAs($member)->get(route('teams.analytics.export.csv', $team));
        $memberCsv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Scrum Personal Analytics Report', $memberCsv->streamedContent());

        // Print views
        $this->actingAs($manager)->get(route('teams.analytics.print', $team))->assertOk()->assertSee('Print / Save as PDF')->assertSee('Dashboard v1');
        $this->actingAs($manager)->get(route('analytics.company.print'))->assertOk()->assertSee('Company-Wide Admin Analytics');
        $this->actingAs($member)->get(route('teams.analytics.print', $team))->assertOk()->assertSee('Personal Analytics');
    }
}
