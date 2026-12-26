<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ContributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContributionTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_contribution_scoring_and_project_progress_exclude_private_dms(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Maya']);
        $alice = User::factory()->member()->create(['name' => 'Alice Coder']);
        $bob = User::factory()->member()->create(['name' => 'Bob Reviewer']);

        $team = Team::create(['name' => 'Delivery Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);

        $projectA = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Core Platform']);
        $projectB = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Docs Site']);
        $projectA->members()->attach([$manager->id, $alice->id, $bob->id]);
        $projectB->members()->attach([$manager->id, $bob->id]);

        // Alice: 1 High completed on time (5 + 1 = 6 pts) + 2 team messages (1 pt) = 7 pts
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Build Auth Engine',
            'status' => Task::STATUS_DONE,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $alice->id,
            'created_by' => $manager->id,
            'due_date' => now()->addDays(2)->toDateString(),
            'completed_at' => now(),
        ]);

        Message::create(['team_id' => $team->id, 'sender_id' => $alice->id, 'type' => Message::TYPE_TEXT, 'body' => 'Update 1']);
        Message::create(['team_id' => $team->id, 'sender_id' => $alice->id, 'type' => Message::TYPE_TEXT, 'body' => 'Update 2']);

        // Bob: 1 task Doing (1 pt) + 1 private DM (MUST NOT count!) = 1 pt
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Test Edge Cases',
            'status' => Task::STATUS_DOING,
            'priority' => Task::PRIORITY_MEDIUM,
            'assigned_to' => $bob->id,
            'created_by' => $manager->id,
        ]);

        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectB->id,
            'title' => 'Write API Guide',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_LOW,
            'assigned_to' => $bob->id,
            'created_by' => $manager->id,
        ]);

        Message::create([
            'team_id' => $team->id,
            'sender_id' => $bob->id,
            'recipient_id' => $alice->id,
            'type' => Message::TYPE_TEXT,
            'body' => 'Private note',
        ]);

        $report = app(ContributionService::class)->buildReport($team);
        $this->assertSame(33, $report['kpis']['overall_progress_percent']); // 1 / 3 done
        $this->assertSame(8.0, $report['kpis']['total_points']);

        $aliceRow = $report['member_scores']->firstWhere('user.id', $alice->id);
        $bobRow = $report['member_scores']->firstWhere('user.id', $bob->id);

        $this->assertSame(7.0, $aliceRow['score_points']);
        $this->assertSame(87.5, $aliceRow['contribution_percent']);
        $this->assertSame(1.0, $bobRow['score_points']);
        $this->assertSame(0, $bobRow['team_messages_count']);
        $this->assertSame(12.5, $bobRow['contribution_percent']);

        // Both Manager and Member Teams pages link to contributions
        $this->actingAs($manager)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.contributions.index', $team));
        $this->actingAs($bob)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.contributions.index', $team));

        // Both Manager and Member can view contributions page & PDF print view
        $this->actingAs($bob)
            ->get(route('teams.contributions.index', $team))
            ->assertOk()
            ->assertSee('Contribution Tracking &amp; Reporting', false)
            ->assertSee('Alice Coder')
            ->assertSee('Build Auth Engine')
            ->assertSee('Test Edge Cases')
            ->assertSee('Write API Guide')
            ->assertSee('Export PDF Report');

        // Project filter scopes to Core Platform only (excludes Docs Site task)
        $this->actingAs($manager)
            ->get(route('teams.contributions.index', ['team' => $team, 'project' => $projectA->id]))
            ->assertOk()
            ->assertSee('Build Auth Engine')
            ->assertDontSee('Write API Guide');

        // Print-ready PDF report
        $this->actingAs($manager)
            ->get(route('teams.contributions.print', $team))
            ->assertOk()
            ->assertSee('Print / Save as PDF')
            ->assertSee('Build Auth Engine')
            ->assertSee('87.5%');
    }

    public function test_outsiders_cannot_access_contributions_or_cross_team_project_filter(): void
    {
        $owner = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
        $stranger = User::factory()->member()->create();

        $team = Team::create(['name' => 'Alpha', 'created_by' => $owner->id]);
        $otherTeam = Team::create(['name' => 'Beta', 'created_by' => $otherManager->id]);
        $otherProject = Project::create(['team_id' => $otherTeam->id, 'created_by' => $otherManager->id, 'name' => 'Other Proj']);

        $this->actingAs($stranger)->get(route('teams.contributions.index', $team))->assertForbidden();
        $this->actingAs($stranger)->get(route('teams.contributions.print', $team))->assertForbidden();
        $this->actingAs($otherManager)->get(route('teams.contributions.index', $team))->assertForbidden();

        // Owner cannot filter by another team's project
        $this->actingAs($owner)
            ->get(route('teams.contributions.index', ['team' => $team, 'project' => $otherProject->id]))
            ->assertNotFound();
    }
}
