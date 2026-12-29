<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndCorePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_guests_to_login_and_authenticated_users_to_home(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('home'));
    }

    public function test_guests_cannot_access_home_or_teams(): void
    {
        $this->get('/home')->assertRedirect(route('login'));
        $this->get('/teams')->assertRedirect(route('login'));
    }

    public function test_registration_redirects_to_login_and_allows_same_email_for_both_account_types(): void
    {
        $this->post('/register', [
            'account_type' => 'manager',
            'name' => 'Safwan Manager',
            'email' => 'safwan@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('prefill_email', 'safwan@example.com')
            ->assertSessionHas('prefill_account_type', 'manager');

        $this->post('/register', [
            'account_type' => 'member',
            'name' => 'Safwan Member',
            'email' => 'safwan@example.com',
            'password' => 'memberpass123',
            'password_confirmation' => 'memberpass123',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('prefill_account_type', 'member');

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', [
            'email' => 'safwan@example.com',
            'account_type' => 'manager',
            'name' => 'Safwan Manager',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'safwan@example.com',
            'account_type' => 'member',
            'name' => 'Safwan Member',
        ]);

        // Duplicate (email, account_type) must fail validation
        $this->post('/register', [
            'account_type' => 'manager',
            'name' => 'Duplicate Manager',
            'email' => 'safwan@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 2);
    }

    public function test_login_respects_account_type_and_redirects_to_home(): void
    {
        User::factory()->manager()->create([
            'email' => 'dual@example.com',
            'password' => 'manager-secret',
        ]);

        User::factory()->member()->create([
            'email' => 'dual@example.com',
            'password' => 'member-secret',
        ]);

        // Wrong password for selected account type fails
        $this->post('/login', [
            'account_type' => 'manager',
            'email' => 'dual@example.com',
            'password' => 'member-secret',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        // Matching credentials + account type succeeds
        $this->post('/login', [
            'account_type' => 'manager',
            'email' => 'dual@example.com',
            'password' => 'manager-secret',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->isManager());
    }

    public function test_password_reset_updates_only_the_targeted_account_type(): void
    {
        $manager = User::factory()->manager()->create([
            'email' => 'dual@example.com',
            'password' => 'old-manager-pass',
        ]);

        $member = User::factory()->member()->create([
            'email' => 'dual@example.com',
            'password' => 'old-member-pass',
        ]);

        $this->post('/forgot-password', [
            'account_type' => 'member',
            'email' => 'dual@example.com',
        ])->assertSessionHas('status');

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'dual@example.com',
            'account_type' => 'member',
        ]);

        // Seed a known plain token for deterministic assertion
        $plainToken = 'test-reset-token-123';
        DB::table('password_reset_tokens')
            ->where('email', 'dual@example.com')
            ->where('account_type', 'member')
            ->update(['token' => Hash::make($plainToken), 'created_at' => now()]);

        $this->post('/reset-password', [
            'token' => $plainToken,
            'account_type' => 'member',
            'email' => 'dual@example.com',
            'password' => 'new-member-pass',
            'password_confirmation' => 'new-member-pass',
        ])->assertRedirect(route('login'));

        $manager->refresh();
        $member->refresh();

        $this->assertTrue(Hash::check('old-manager-pass', $manager->password));
        $this->assertTrue(Hash::check('new-member-pass', $member->password));
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'dual@example.com',
            'account_type' => 'member',
        ]);
    }

    public function test_logout_clears_authentication(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_home_page_renders_welcome_checklist_and_pending_tasks(): void
    {
        $user = User::factory()->member()->create(['name' => 'Safwan Noor']);

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertSee('Welcome Back, Safwan Noor')
            ->assertSee('AI summary')
            ->assertSee('Checklist')
            ->assertSee('No alerts')
            ->assertSee('Pending Tasks')
            ->assertSee('No new tasks')
            ->assertSee('Notification')
            ->assertSee('Profile');
    }

    public function test_home_pending_tasks_shows_all_todo_tasks_for_manager_and_member(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();
        $team = Team::create(['name' => 'Core Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $sharedProject = \App\Models\Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Shared App']);
        $sharedProject->members()->attach([$manager->id, $member->id]);

        $managerOnlyProject = \App\Models\Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Private Plan']);
        $managerOnlyProject->members()->attach([$manager->id]);

        \App\Models\Task::create([
            'team_id' => $team->id,
            'project_id' => $sharedProject->id,
            'title' => 'Unassigned Shared To Do',
            'status' => \App\Models\Task::STATUS_TODO,
            'priority' => \App\Models\Task::PRIORITY_MEDIUM,
            'assigned_to' => null,
            'created_by' => $manager->id,
        ]);

        \App\Models\Task::create([
            'team_id' => $team->id,
            'project_id' => $managerOnlyProject->id,
            'title' => 'Manager Only To Do',
            'status' => \App\Models\Task::STATUS_TODO,
            'priority' => \App\Models\Task::PRIORITY_HIGH,
            'assigned_to' => null,
            'created_by' => $manager->id,
        ]);

        \App\Models\Task::create([
            'team_id' => $team->id,
            'project_id' => $sharedProject->id,
            'title' => 'Already Finished Task',
            'status' => \App\Models\Task::STATUS_DONE,
            'priority' => \App\Models\Task::PRIORITY_LOW,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'completed_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get('/home')
            ->assertOk()
            ->assertSee('Unassigned Shared To Do')
            ->assertSee('Manager Only To Do')
            ->assertDontSee('No new tasks');

        $this->actingAs($member)
            ->get('/home')
            ->assertOk()
            ->assertSee('Unassigned Shared To Do')
            ->assertDontSee('Manager Only To Do')
            ->assertDontSee('No new tasks');
    }

    public function test_teams_page_renders_role_specific_layouts(): void
    {
        $manager = User::factory()->manager()->create();
        $member = User::factory()->member()->create();

        // Empty states when no teams exist yet
        $this->actingAs($manager)
            ->get('/teams')
            ->assertOk()
            ->assertDontSee('Manager View')
            ->assertSee('Create new team')
            ->assertSee('Create your first team');

        $this->actingAs($member)
            ->get('/teams')
            ->assertOk()
            ->assertDontSee('Member View')
            ->assertSee('Join a Team')
            ->assertSee('Join your first team');

        // With an active team, full role-specific workspace renders
        $team = Team::create(['name' => 'Demo Team', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Member']);

        $this->actingAs($manager)
            ->get('/teams')
            ->assertOk()
            ->assertSee('Demo Team')
            ->assertDontSee('Manager View')
            ->assertSee('Create new team')
            ->assertSee('Project Settings')
            ->assertSee('Create new project')
            ->assertSee('Show all messages')
            ->assertSeeInOrder([
                'Meetings',
                'Team Folder',
                'See others contribution',
                'Analytics Dashboard',
                'Feedbacks',
                'Support',
            ]);

        $this->actingAs($member)
            ->get('/teams')
            ->assertOk()
            ->assertSee('Demo Team')
            ->assertDontSee('Member View')
            ->assertSee('Join a Team')
            ->assertDontSee('Create new project')
            ->assertDontSee('Project Settings')
            ->assertSee('Show all messages')
            ->assertSeeInOrder([
                'Meetings',
                'Team Folder',
                'See others contribution',
                'Analytics Dashboard',
                'Feedbacks',
                'Support',
            ]);
    }
}
