<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\Project;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingsTest extends TestCase
{
    use RefreshDatabase;

    private function seedTeam(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Max']);
        $alice = User::factory()->member()->create(['name' => 'Alice Dev']);
        $bob = User::factory()->member()->create(['name' => 'Bob QA']);
        $outsider = User::factory()->member()->create(['name' => 'Outsider Eve']);

        $team = Team::create(['name' => 'Standup Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Sprint App']);
        $project->members()->attach([$manager->id, $alice->id, $bob->id]);

        return compact('manager', 'alice', 'bob', 'outsider', 'team', 'project');
    }

    public function test_team_members_can_schedule_start_join_take_notes_and_end_audio_call(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedTeam();

        // Alice schedules a meeting
        $this->actingAs($alice)
            ->post(route('teams.meetings.store', $team), [
                'title' => 'Daily Audio Sync',
                'scheduled_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('teams.meetings.index', $team));

        $meeting = Meeting::firstOrFail();
        $this->assertSame(Meeting::STATUS_SCHEDULED, $meeting->status);
        $this->assertNotEmpty($meeting->room_name);

        // No ongoing call banner yet on Teams page
        $this->actingAs($bob)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertDontSee('Audio call ongoing:');

        // Alice starts the audio call -> redirects into room with audio controls & notes box
        $this->actingAs($alice)
            ->post(route('teams.meetings.start', ['team' => $team, 'meeting' => $meeting]))
            ->assertRedirect(route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]));

        $this->assertSame(Meeting::STATUS_ONGOING, $meeting->fresh()->status);

        // Both Manager and Bob see live ongoing call banner on Teams page
        $this->actingAs($manager)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee('Audio call ongoing: Daily Audio Sync')
            ->assertSee('Join Audio Call');

        $this->actingAs($bob)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee('Audio call ongoing: Daily Audio Sync')
            ->assertSee('Call ongoing');

        // Bob joins the call room and sees Mute Mic, End Call, and Meeting Notes textarea
        $this->actingAs($bob)
            ->get(route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]))
            ->assertOk()
            ->assertSee('Mute Mic')
            ->assertSee('End Call')
            ->assertSee('Meeting Notes')
            ->assertSee($meeting->room_name);

        // Bob saves meeting notes via AJAX during call
        $this->actingAs($bob)
            ->patchJson(route('teams.meetings.notes', ['team' => $team, 'meeting' => $meeting]), [
                'notes' => 'Decided to ship Meetings module Friday.',
            ])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('updated_by', 'Bob QA');

        $this->assertSame('Decided to ship Meetings module Friday.', $meeting->fresh()->notes);

        // Ending call persists final notes and clears ongoing banner
        $this->actingAs($bob)
            ->post(route('teams.meetings.end', ['team' => $team, 'meeting' => $meeting]), [
                'notes' => 'Final notes: ship Friday, test audio on Safari.',
            ])
            ->assertRedirect(route('teams.meetings.index', $team));

        $meeting->refresh();
        $this->assertSame(Meeting::STATUS_ENDED, $meeting->status);
        $this->assertNotNull($meeting->ended_at);
        $this->assertSame('Final notes: ship Friday, test audio on Safari.', $meeting->notes);

        $this->actingAs($manager)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertDontSee('Audio call ongoing:');
    }

    public function test_instant_call_starts_ongoing_immediately_and_outsiders_are_blocked(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'outsider' => $outsider, 'team' => $team] = $this->seedTeam();

        // Outsider blocked from meetings & notes
        $this->actingAs($outsider)->get(route('teams.meetings.index', $team))->assertForbidden();
        $this->actingAs($outsider)->post(route('teams.meetings.store', $team), ['title' => 'Hack', 'start_now' => 1])->assertForbidden();

        // Manager starts instant call
        $this->actingAs($manager)
            ->post(route('teams.meetings.store', $team), [
                'title' => 'Quick Huddle',
                'start_now' => 1,
            ])
            ->assertRedirect();

        $meeting = Meeting::firstOrFail();
        $this->assertSame(Meeting::STATUS_ONGOING, $meeting->status);

        $this->actingAs($outsider)
            ->get(route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]))
            ->assertForbidden();

        // Non-creator member cannot delete manager's meeting
        $this->actingAs($bob)
            ->delete(route('teams.meetings.destroy', ['team' => $team, 'meeting' => $meeting]))
            ->assertForbidden();

        // Alice can join; Manager (creator) can delete
        $this->actingAs($alice)->get(route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]))->assertOk();
        $this->actingAs($manager)->delete(route('teams.meetings.destroy', ['team' => $team, 'meeting' => $meeting]))->assertRedirect();
        $this->assertDatabaseMissing('meetings', ['id' => $meeting->id]);
    }
}
