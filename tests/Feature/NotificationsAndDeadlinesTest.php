<?php

namespace Tests\Feature;

use App\Mail\DeadlineWarningMail;
use App\Models\AppNotification;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationsAndDeadlinesTest extends TestCase
{
    use RefreshDatabase;

    public function test_detects_cross_project_deadline_collisions_upcoming_and_overdue_with_dedupe(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        $team = Team::create(['name' => 'Launch Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $projectA = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Web App']);
        $projectB = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Mobile App']);
        $projectA->members()->attach([$manager->id, $member->id]);
        $projectB->members()->attach([$manager->id, $member->id]);

        $collisionDate = now()->addDays(2)->toDateString();

        // Cross-project collision: same date across Web App & Mobile App
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Finalize Web API',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => $collisionDate,
        ]);
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectB->id,
            'title' => 'Mobile Beta Build',
            'status' => Task::STATUS_DOING,
            'priority' => Task::PRIORITY_MEDIUM,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => $collisionDate,
        ]);

        // Same-project pair on another date should NOT create a cross-project collision
        $sameProjDate = now()->addDays(10)->toDateString();
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Task X',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_LOW,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => $sameProjDate,
        ]);
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Task Y',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_LOW,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => $sameProjDate,
        ]);

        // Overdue task
        Task::create([
            'team_id' => $team->id,
            'project_id' => $projectA->id,
            'title' => 'Missed Spec',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);

        $service = app(NotificationService::class);
        $first = $service->syncForUser($member, sendEmail: false);
        $this->assertCount(1, $first['collisions']);
        $this->assertCount(1, $first['overdue']);
        $this->assertCount(2, $first['upcoming']);
        $this->assertSame(4, $first['created']);

        // Running again must deduplicate cleanly
        $second = $service->syncForUser($member, sendEmail: false);
        $this->assertSame(0, $second['created']);

        // Notifications page & navbar dropdown render live alerts
        $this->actingAs($member)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('2 projects collide on')
            ->assertSee('Finalize Web API')
            ->assertSee('Mobile Beta Build')
            ->assertSee('Missed Spec');

        $this->actingAs($member)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('View all notifications');
    }

    public function test_email_warnings_send_once_and_console_command_works(): void
    {
        Mail::fake();

        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create(['email' => 'dev@example.com']);
        $team = Team::create(['name' => 'Alert Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Core']);
        $project->members()->attach([$manager->id, $member->id]);

        Task::create([
            'team_id' => $team->id,
            'project_id' => $project->id,
            'title' => 'Submit Deliverable',
            'status' => Task::STATUS_TODO,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => now()->addDay()->toDateString(),
        ]);

        // Trigger email via UI button endpoint
        $this->actingAs($member)
            ->post(route('notifications.send-emails'))
            ->assertRedirect();

        Mail::assertSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('dev@example.com'));
        Mail::assertSent(DeadlineWarningMail::class, 1);

        // Second click does not re-send already emailed alerts
        $this->actingAs($member)
            ->post(route('notifications.send-emails'))
            ->assertRedirect();
        Mail::assertSent(DeadlineWarningMail::class, 1);

        // Console command runs cleanly
        $this->artisan('scrum:send-deadline-warnings')->assertSuccessful();
    }

    public function test_task_assignment_creates_in_app_notification_and_enforces_ownership(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Boss Ben']);
        $member = User::factory()->member()->create();
        $stranger = User::factory()->member()->create();

        $team = Team::create(['name' => 'Ops', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Employee']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Infra']);
        $project->members()->attach([$manager->id, $member->id]);

        $this->actingAs($manager)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Configure SMTP',
                'priority' => Task::PRIORITY_HIGH,
                'assigned_to' => $member->id,
            ])
            ->assertRedirect();

        $notification = AppNotification::where('user_id', $member->id)
            ->where('type', AppNotification::TYPE_TASK_ASSIGNED)
            ->firstOrFail();

        $this->assertStringContainsString('Configure SMTP', $notification->title);

        // Stranger cannot read or delete member's notification
        $this->actingAs($stranger)->patch(route('notifications.read', $notification))->assertForbidden();
        $this->actingAs($stranger)->delete(route('notifications.destroy', $notification))->assertForbidden();

        // Owner can mark read & dismiss
        $this->actingAs($member)->patch(route('notifications.read', $notification))->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);

        $this->actingAs($member)->delete(route('notifications.destroy', $notification))->assertRedirect();
        $this->assertDatabaseMissing('app_notifications', ['id' => $notification->id]);
    }

    public function test_managers_do_not_receive_alerts_or_emails_while_members_receive_both_on_assignment(): void
    {
        Mail::fake();

        $manager = User::factory()->manager()->create(['email' => 'mgr@example.com']);
        $member = User::factory()->member()->create(['email' => 'mem@example.com']);

        $team = Team::create(['name' => 'Alpha', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Web Portal',
            'status' => Project::STATUS_ACTIVE,
            'deadline' => now()->addDay()->toDateString(),
        ]);
        $project->members()->attach([$manager->id, $member->id]);

        // Manager receives zero alerts & zero emails from sync and scheduled command
        $mgrResult = app(NotificationService::class)->syncForUser($manager, sendEmail: true);
        $this->assertSame(0, $mgrResult['created']);
        $this->assertSame(0, $mgrResult['emailed']);
        $this->actingAs($manager)->get(route('notifications.index'))->assertOk()->assertSee('No notifications or deadline alerts.');

        $this->artisan('scrum:send-deadline-warnings')->assertSuccessful();
        Mail::assertNotSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('mgr@example.com'));

        // Assigning a task to a member immediately creates in-app alert + sends email to member
        $this->actingAs($manager)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Ship Login Page',
                'assigned_to' => $member->id,
                'due_date' => now()->addDays(2)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('app_notifications', ['user_id' => $manager->id]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $member->id,
            'type' => AppNotification::TYPE_TASK_ASSIGNED,
        ]);

        Mail::assertSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('mem@example.com'));
        Mail::assertNotSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('mgr@example.com'));
    }

    public function test_unassigned_todo_due_today_alerts_and_emails_all_project_members_automatically(): void
    {
        Mail::fake();

        $manager = User::factory()->manager()->create(['email' => 'boss@example.com']);
        $alice = User::factory()->member()->create(['email' => 'alice@example.com']);
        $bob = User::factory()->member()->create(['email' => 'bob@example.com']);

        $team = Team::create(['name' => 'Sprint Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);

        $project = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'Main App',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $project->members()->attach([$manager->id, $alice->id, $bob->id]);

        // Manager creates an unassigned To Do whose deadline is TODAY
        $this->actingAs($manager)
            ->post(route('teams.projects.tasks.store', ['team' => $team, 'project' => $project]), [
                'title' => 'Submit Final Report',
                'assigned_to' => null,
                'due_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        // Both project members immediately get the Due Today in-app alert AND email; manager gets neither
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $alice->id,
            'title' => 'Due today: Submit Final Report',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $bob->id,
            'title' => 'Due today: Submit Final Report',
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id' => $manager->id,
        ]);

        Mail::assertSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('alice@example.com'));
        Mail::assertSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('bob@example.com'));
        Mail::assertNotSent(DeadlineWarningMail::class, fn ($mail) => $mail->hasTo('boss@example.com'));
    }
}
