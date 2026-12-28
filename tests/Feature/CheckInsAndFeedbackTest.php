<?php

namespace Tests\Feature;

use App\Models\PeerFeedback;
use App\Models\Project;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WeeklyCheckIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInsAndFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function seedTeam(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Maya']);
        $alice = User::factory()->member()->create(['name' => 'Alice Dev']);
        $bob = User::factory()->member()->create(['name' => 'Bob QA']);
        $charlie = User::factory()->member()->create(['name' => 'Charlie UI']);
        $outsider = User::factory()->member()->create(['name' => 'Outsider Eve']);

        $team = Team::create(['name' => 'Review Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $charlie->id, 'role' => 'Designer']);

        $completedProject = Project::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'name' => 'MVP Launch',
            'status' => Project::STATUS_COMPLETED,
        ]);

        return compact('manager', 'alice', 'bob', 'charlie', 'outsider', 'team', 'completedProject');
    }

    public function test_peer_feedback_star_ratings_and_visibility_rules(): void
    {
        [
            'manager' => $manager,
            'alice' => $alice,
            'bob' => $bob,
            'charlie' => $charlie,
            'outsider' => $outsider,
            'team' => $team,
            'completedProject' => $project,
        ] = $this->seedTeam();

        // Both Manager and Member Teams pages link to Feedbacks
        $this->actingAs($manager)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.feedback.index', $team));
        $this->actingAs($alice)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.feedback.index', $team));

        // Outsider blocked
        $this->actingAs($outsider)->get(route('teams.feedback.index', $team))->assertForbidden();

        // Self-rating and invalid rating blocked
        $this->actingAs($alice)
            ->post(route('teams.feedback.store', $team), [
                'to_user_id' => $alice->id,
                'rating' => 5,
                'message' => 'I am great',
            ])
            ->assertSessionHasErrors('to_user_id');

        $this->actingAs($alice)
            ->post(route('teams.feedback.store', $team), [
                'to_user_id' => $bob->id,
                'rating' => 6,
                'message' => 'Too high',
            ])
            ->assertSessionHasErrors('rating');

        // Manager rates Alice
        $this->actingAs($manager)
            ->post(route('teams.feedback.store', $team), [
                'to_user_id' => $alice->id,
                'project_id' => $project->id,
                'rating' => 5,
                'message' => 'Great backend ownership.',
            ])
            ->assertRedirect();

        // Alice rates Bob
        $this->actingAs($alice)
            ->post(route('teams.feedback.store', $team), [
                'to_user_id' => $bob->id,
                'project_id' => $project->id,
                'rating' => 4,
                'message' => 'Thorough QA coverage.',
            ])
            ->assertRedirect();

        // Manager sees ALL peer feedback across the team (peer sender hidden as Anonymous Teammate)
        $this->actingAs($manager)
            ->get(route('teams.feedback.index', $team))
            ->assertOk()
            ->assertSee('Great backend ownership.')
            ->assertSee('Manager Maya')
            ->assertSee('Thorough QA coverage.')
            ->assertSee('Anonymous Teammate');

        // Bob (recipient) sees anonymous teammate, NOT Alice Dev as sender of the peer feedback
        $this->actingAs($bob)
            ->get(route('teams.feedback.index', $team))
            ->assertOk()
            ->assertSee('Thorough QA coverage.')
            ->assertSee('Anonymous Teammate');

        // Assert manager-sent feedback still shows sender name and peer feedback stays anonymous
        $managerFb = PeerFeedback::where('from_user_id', $manager->id)->with('sender')->firstOrFail();
        $peerFb = PeerFeedback::where('from_user_id', $alice->id)->with('sender')->firstOrFail();
        $this->assertSame('Manager Maya', $managerFb->displaySenderName());
        $this->assertSame('Anonymous Teammate', $peerFb->displaySenderName());

        // Alice sees feedback she received and gave
        $this->actingAs($alice)
            ->get(route('teams.feedback.index', $team))
            ->assertOk()
            ->assertSee('Great backend ownership.')
            ->assertSee('Thorough QA coverage.');

        // Charlie (unrelated member) does NOT see private peer feedback between others
        $this->actingAs($charlie)
            ->get(route('teams.feedback.index', $team))
            ->assertOk()
            ->assertDontSee('Great backend ownership.')
            ->assertDontSee('Thorough QA coverage.');

        // Non-sender member cannot delete manager's feedback
        $fb = PeerFeedback::where('from_user_id', $manager->id)->firstOrFail();
        $this->actingAs($alice)->delete(route('teams.feedback.destroy', ['team' => $team, 'feedback' => $fb]))->assertForbidden();

        // Manager can delete
        $this->actingAs($manager)->delete(route('teams.feedback.destroy', ['team' => $team, 'feedback' => $fb]))->assertRedirect();
        $this->assertDatabaseMissing('peer_feedback', ['id' => $fb->id]);
    }

    public function test_weekly_check_ins_upsert_and_manager_oversight(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedTeam();

        // Alice submits weekly check-in
        $this->actingAs($alice)
            ->post(route('teams.checkins.store', $team), [
                'completed_work' => 'Finished auth module.',
                'next_steps' => 'Start meetings UI.',
                'blockers' => 'Waiting on assets.',
                'mood_rating' => 4,
            ])
            ->assertRedirect(route('teams.feedback.index', ['team' => $team, 'tab' => 'checkins']));

        // Resubmitting for same week updates instead of duplicating
        $this->actingAs($alice)
            ->post(route('teams.checkins.store', $team), [
                'completed_work' => 'Finished auth + teams module.',
                'next_steps' => 'Start meetings UI.',
                'blockers' => '',
                'mood_rating' => 5,
            ])
            ->assertRedirect();

        $this->assertSame(1, WeeklyCheckIn::where('team_id', $team->id)->where('user_id', $alice->id)->count());

        // Manager sees Alice's updated check-in
        $this->actingAs($manager)
            ->get(route('teams.feedback.index', ['team' => $team, 'tab' => 'checkins']))
            ->assertOk()
            ->assertSee('Finished auth + teams module.')
            ->assertSee('Great (5/5)');

        // Bob only sees his own check-in history (not Alice's)
        $this->actingAs($bob)
            ->get(route('teams.feedback.index', ['team' => $team, 'tab' => 'checkins']))
            ->assertOk()
            ->assertDontSee('Finished auth + teams module.');
    }
}
