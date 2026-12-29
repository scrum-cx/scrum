<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Poll;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommunicationFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function seedTeam(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Max']);
        $alice = User::factory()->member()->create(['name' => 'Alice Dev']);
        $bob = User::factory()->member()->create(['name' => 'Bob QA']);
        $outsider = User::factory()->member()->create(['name' => 'Outsider Eve']);

        $team = Team::create(['name' => 'Comms Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'QA']);

        return compact('manager', 'alice', 'bob', 'outsider', 'team');
    }

    public function test_team_group_chat_and_sidebar_previews_work(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'outsider' => $outsider, 'team' => $team] = $this->seedTeam();

        // Outsider blocked
        $this->actingAs($outsider)->get(route('teams.messages.index', $team))->assertForbidden();
        $this->actingAs($outsider)->postJson(route('teams.messages.store', $team), ['body' => 'Sneak'])->assertForbidden();

        // Manager posts team message
        $this->actingAs($manager)
            ->postJson(route('teams.messages.store', $team), ['body' => 'Welcome to Sprint 2!'])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Welcome to Sprint 2!');

        // Sidebar on Teams page shows live preview + link
        $this->actingAs($alice)
            ->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee('Welcome to Sprint 2!')
            ->assertSee(route('teams.messages.index', $team));

        // Two-pane Messages page renders message and polling feed returns it
        $this->actingAs($alice)
            ->get(route('teams.messages.index', $team))
            ->assertOk()
            ->assertSee('Welcome to Sprint 2!')
            ->assertSee('Manager Max');

        $this->actingAs($alice)
            ->getJson(route('teams.messages.feed', ['team' => $team, 'after_id' => 0]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Welcome to Sprint 2!');
    }

    public function test_media_and_file_attachments_upload_serve_safely_and_block_executables(): void
    {
        Storage::fake('local');
        ['alice' => $alice, 'bob' => $bob, 'outsider' => $outsider, 'team' => $team] = $this->seedTeam();

        // Reject unsafe executable upload
        $this->actingAs($alice)
            ->postJson(route('teams.messages.store', $team), [
                'attachment' => UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('attachment');

        // Allow arbitrary safe code/document file types ("files of any sort")
        $this->actingAs($alice)
            ->postJson(route('teams.messages.store', $team), [
                'attachment' => UploadedFile::fake()->create('schema.sql', 12, 'application/sql'),
            ])
            ->assertCreated()
            ->assertJsonPath('message.attachment.name', 'schema.sql');

        // Upload valid image to team chat
        $image = UploadedFile::fake()->image('mockup.png', 200, 200);
        $res = $this->actingAs($alice)
            ->postJson(route('teams.messages.store', $team), [
                'body' => 'Latest wireframe',
                'attachment' => $image,
            ])
            ->assertCreated()
            ->assertJsonPath('message.type', Message::TYPE_MEDIA)
            ->assertJsonPath('message.attachment.is_image', true);

        $messageId = $res->json('message.id');
        $message = Message::findOrFail($messageId);
        Storage::disk('local')->assertExists($message->attachment_path);

        // Teammate can view attachment; outsider cannot
        $this->actingAs($bob)
            ->get(route('teams.messages.attachment', ['team' => $team, 'message' => $message]))
            ->assertOk();

        $this->actingAs($outsider)
            ->get(route('teams.messages.attachment', ['team' => $team, 'message' => $message]))
            ->assertForbidden();
    }

    public function test_direct_messages_and_dm_attachments_are_private_to_participants(): void
    {
        Storage::fake('local');
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedTeam();

        $pdf = UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf');
        $res = $this->actingAs($alice)
            ->postJson(route('teams.messages.store', $team), [
                'recipient_id' => $bob->id,
                'body' => 'Private DM for Bob',
                'attachment' => $pdf,
            ])
            ->assertCreated();

        $dm = Message::findOrFail($res->json('message.id'));

        // Bob sees it in DM feed
        $this->actingAs($bob)
            ->getJson(route('teams.messages.feed', ['team' => $team, 'dm' => $alice->id, 'after_id' => 0]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Private DM for Bob');

        // Manager cannot see or download private DM between Alice & Bob
        $this->actingAs($manager)
            ->get(route('teams.messages.attachment', ['team' => $team, 'message' => $dm]))
            ->assertForbidden();

        $this->actingAs($manager)
            ->deleteJson(route('teams.messages.destroy', ['team' => $team, 'message' => $dm]))
            ->assertForbidden();

        // Sender can delete own DM and file is removed from storage
        $this->actingAs($alice)
            ->deleteJson(route('teams.messages.destroy', ['team' => $team, 'message' => $dm]))
            ->assertOk();

        $this->assertDatabaseMissing('messages', ['id' => $dm->id]);
        Storage::disk('local')->assertMissing($dm->attachment_path);
    }

    public function test_users_can_create_polls_vote_and_switch_votes_live(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedTeam();

        // Needs at least 2 options
        $this->actingAs($manager)
            ->postJson(route('teams.polls.store', $team), [
                'question' => 'Meeting time?',
                'options' => ['10 AM'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('options');

        $res = $this->actingAs($manager)
            ->postJson(route('teams.polls.store', $team), [
                'question' => 'Best sprint demo slot?',
                'options' => ['Friday 2 PM', 'Friday 4 PM', 'Saturday 10 AM'],
            ])
            ->assertCreated()
            ->assertJsonPath('message.type', Message::TYPE_POLL)
            ->assertJsonPath('message.poll.total_votes', 0);

        $poll = Poll::with('options')->findOrFail($res->json('message.poll.id'));
        [$opt1, $opt2] = $poll->options;

        // Alice votes for option 1
        $this->actingAs($alice)
            ->postJson(route('teams.polls.vote', ['team' => $team, 'poll' => $poll]), ['option_id' => $opt1->id])
            ->assertOk()
            ->assertJsonPath('poll.total_votes', 1)
            ->assertJsonPath('poll.user_option_id', $opt1->id)
            ->assertJsonPath('poll.options.0.percent', 100);

        // Bob votes for option 1
        $this->actingAs($bob)
            ->postJson(route('teams.polls.vote', ['team' => $team, 'poll' => $poll]), ['option_id' => $opt1->id])
            ->assertOk()
            ->assertJsonPath('poll.total_votes', 2);

        // Alice switches vote to option 2 (no duplicate vote row)
        $this->actingAs($alice)
            ->postJson(route('teams.polls.vote', ['team' => $team, 'poll' => $poll]), ['option_id' => $opt2->id])
            ->assertOk()
            ->assertJsonPath('poll.total_votes', 2)
            ->assertJsonPath('poll.options.0.votes', 1)
            ->assertJsonPath('poll.options.1.votes', 1)
            ->assertJsonPath('poll.options.1.percent', 50);

        // Feed includes live poll tallies
        $this->actingAs($manager)
            ->getJson(route('teams.messages.feed', ['team' => $team, 'after_id' => $poll->message_id]))
            ->assertOk()
            ->assertJsonPath('polls.0.total_votes', 2);
    }
}
