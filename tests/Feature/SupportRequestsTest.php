<?php

namespace Tests\Feature;

use App\Models\SupportRequest;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_submits_support_request_manager_marks_solved_and_member_sees_status(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Maya']);
        $alice = User::factory()->member()->create(['name' => 'Alice Dev']);
        $bob = User::factory()->member()->create(['name' => 'Bob QA']);
        $outsider = User::factory()->member()->create();

        $team = Team::create(['name' => 'Help Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);

        // Teams pages link to Support
        $this->actingAs($manager)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.support.index', $team));
        $this->actingAs($alice)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.support.index', $team));

        // Outsider blocked
        $this->actingAs($outsider)->get(route('teams.support.index', $team))->assertForbidden();

        // Alice creates a support request
        $this->actingAs($alice)
            ->post(route('teams.support.store', $team), [
                'subject' => 'Missing folder permission',
                'category' => 'access',
                'description' => 'I need access to the QA folder.',
            ])
            ->assertRedirect(route('teams.support.index', $team));

        $req = SupportRequest::firstOrFail();
        $this->assertSame(SupportRequest::STATUS_OPEN, $req->status);

        // Alice sees it as Unsolved; Bob does not see Alice's private support request
        $this->actingAs($alice)
            ->get(route('teams.support.index', $team))
            ->assertOk()
            ->assertSee('Missing folder permission')
            ->assertSee('Unsolved');

        $this->actingAs($bob)
            ->get(route('teams.support.index', $team))
            ->assertOk()
            ->assertDontSee('Missing folder permission');

        // Member cannot mark solved or reopen
        $this->actingAs($alice)->patch(route('teams.support.solve', ['team' => $team, 'supportRequest' => $req]))->assertForbidden();

        // Manager sees it and marks solved with note
        $this->actingAs($manager)
            ->get(route('teams.support.index', $team))
            ->assertOk()
            ->assertSee('Missing folder permission')
            ->assertSee('Alice Dev')
            ->assertSee('Mark as Solved');

        $this->actingAs($manager)
            ->patch(route('teams.support.solve', ['team' => $team, 'supportRequest' => $req]), [
                'manager_note' => 'Granted access now!',
            ])
            ->assertRedirect();

        $req->refresh();
        $this->assertSame(SupportRequest::STATUS_SOLVED, $req->status);
        $this->assertSame('Granted access now!', $req->manager_note);

        // Alice now sees Solved + manager note
        $this->actingAs($alice)
            ->get(route('teams.support.index', ['team' => $team, 'status' => 'solved']))
            ->assertOk()
            ->assertSee('Solved')
            ->assertSee('Granted access now!')
            ->assertSee('Manager Maya');

        // Manager can reopen
        $this->actingAs($manager)
            ->patch(route('teams.support.reopen', ['team' => $team, 'supportRequest' => $req]))
            ->assertRedirect();

        $this->assertSame(SupportRequest::STATUS_OPEN, $req->fresh()->status);
    }
}
