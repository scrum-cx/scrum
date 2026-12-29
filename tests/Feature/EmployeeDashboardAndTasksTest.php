<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDashboardAndTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_assign_and_delete_tasks_and_member_cannot(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Dev Dan']);
        $outsider = User::factory()->member()->create();

        $team = Team::create(['name' => 'Build Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Core App',
        ]);
        $project->members()->attach([$manager->id, $member->id]);

        // Outsider cannot be assigned
        $this->actingAs($manager)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Bad Task',
                'priority' => Task::PRIORITY_HIGH,
                'assigned_to' => $outsider->id,
            ])
            ->assertSessionHasErrors('assigned_to');

        // Manager creates task assigned to member
        $this->actingAs($manager)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Ship Kanban Board',
                'priority' => Task::PRIORITY_HIGH,
                'assigned_to' => $member->id,
                'due_date' => now()->addDays(2)->toDateString(),
            ])
            ->assertRedirect();

        $task = Task::firstOrFail();
        $this->assertSame(Task::STATUS_TODO, $task->status);
        $this->assertSame($member->id, $task->assigned_to);
        $this->assertNull($task->completed_at);

        // Member cannot create, edit details, or delete tasks
        $this->actingAs($member)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Blocked Task',
                'priority' => Task::PRIORITY_LOW,
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->put(route('teams.projects.tasks.update', ['team' => $team, 'project' => $project, 'task' => $task]), [
                'title' => 'Edited',
                'priority' => Task::PRIORITY_LOW,
                'status' => Task::STATUS_TODO,
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->delete(route('teams.projects.tasks.destroy', ['team' => $team, 'project' => $project, 'task' => $task]))
            ->assertForbidden();

        // Manager deletes task
        $this->actingAs($manager)
            ->delete(route('teams.projects.tasks.destroy', ['team' => $team, 'project' => $project, 'task' => $task]))
            ->assertRedirect();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_member_can_move_tasks_across_todo_doing_done_and_completed_at_updates(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $stranger = User::factory()->member()->create();

        $team = Team::create(['name' => 'Sprint Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'API']);
        $project->members()->attach([$manager->id, $member->id]);

        $task = Task::create([
            'team_id' => $team->id,
            'project_id' => $project->id,
            'title' => 'Write tests',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_MEDIUM,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
        ]);

        // Stranger blocked
        $this->actingAs($stranger)
            ->patch(route('teams.projects.tasks.status', ['team' => $team, 'project' => $project, 'task' => $task]), [
                'status' => Task::STATUS_DONE,
            ])
            ->assertForbidden();

        // Move To Do -> Doing
        $this->actingAs($member)
            ->patch(route('teams.projects.tasks.status', ['team' => $team, 'project' => $project, 'task' => $task]), [
                'status' => Task::STATUS_DOING,
            ])
            ->assertRedirect();
        $this->assertSame(Task::STATUS_DOING, $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);

        // Move Doing -> Done
        $this->actingAs($member)
            ->patch(route('teams.projects.tasks.status', ['team' => $team, 'project' => $project, 'task' => $task]), [
                'status' => Task::STATUS_DONE,
            ])
            ->assertRedirect();
        $this->assertSame(Task::STATUS_DONE, $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);

        // Move back Done -> To Do clears completed_at
        $this->actingAs($member)
            ->patch(route('teams.projects.tasks.status', ['team' => $team, 'project' => $project, 'task' => $task]), [
                'status' => Task::STATUS_TODO,
            ])
            ->assertRedirect();
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_employee_personal_dashboard_shows_cross_project_tasks_deadlines_and_board(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['name' => 'Safwan Member']);
        $teammate = User::factory()->member()->create(['name' => 'Other Member']);

        $teamA = Team::create(['name' => 'Team Alpha', 'created_by' => $manager->id]);
        $teamB = Team::create(['name' => 'Team Beta', 'created_by' => $manager->id]);

        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $member->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $teamA->id, 'user_id' => $teammate->id, 'role' => 'Designer']);

        TeamMember::create(['team_id' => $teamB->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $teamB->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $projA = Project::create(['team_id' => $teamA->id, 'created_by' => $manager->id, 'name' => 'Project One']);
        $projB = Project::create(['team_id' => $teamB->id, 'created_by' => $manager->id, 'name' => 'Project Two']);
        $projA->members()->attach([$manager->id, $member->id, $teammate->id]);
        $projB->members()->attach([$manager->id, $member->id]);

        Task::create([
            'team_id' => $teamA->id,
            'project_id' => $projA->id,
            'title' => 'Alpha This Week Task',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => now()->endOfWeek()->toDateString(),
        ]);

        Task::create([
            'team_id' => $teamB->id,
            'project_id' => $projB->id,
            'title' => 'Beta Cross Project Task',
            'status' => Task::STATUS_DOING,
            'priority' => Task::PRIORITY_MEDIUM,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        Task::create([
            'team_id' => $teamA->id,
            'project_id' => $projA->id,
            'title' => 'Finished Task',
            'status' => Task::STATUS_DONE,
            'priority' => Task::PRIORITY_LOW,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'completed_at' => now(),
        ]);

        Task::create([
            'team_id' => $teamA->id,
            'project_id' => $projA->id,
            'title' => 'Teammate Only Task',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_LOW,
            'assigned_to' => $teammate->id,
            'created_by' => $manager->id,
            'due_date' => now()->addDay()->toDateString(),
        ]);

        $this->actingAs($member)
            ->get(route('teams.analytics.index', $teamA))
            ->assertOk()
            ->assertSee('Employee Personal Dashboard')
            ->assertSee('My Tasks This Week')
            ->assertSee('Upcoming Deadlines (All Projects)')
            ->assertSee('My Contribution Trend (8 Weeks)')
            ->assertSee('My To Do / Doing / Done Board')
            ->assertSee('Alpha This Week Task')
            ->assertSee('Beta Cross Project Task')
            ->assertSee('Finished Task')
            ->assertDontSee('Teammate Only Task');

        // Manager analytics now lights up with live task counts too
        $this->actingAs($manager)
            ->get(route('teams.analytics.index', $teamA))
            ->assertOk()
            ->assertDontSee('Live Task Metrics Active')
            ->assertSee('Tasks (Done / Left)');

        $csv = $this->actingAs($member)->get(route('teams.analytics.export.csv', $teamA));
        $csv->assertOk();
        $this->assertStringContainsString('Alpha This Week Task', $csv->streamedContent());
        $this->assertStringContainsString('Beta Cross Project Task', $csv->streamedContent());
    }
}
