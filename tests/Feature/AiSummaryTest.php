<?php

namespace Tests\Feature;

use App\Models\AiUpdate;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WeeklyCheckIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function seedWorkspace(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Maya']);
        $member = User::factory()->member()->create(['name' => 'Safwan Dev']);
        $outsider = User::factory()->member()->create();

        $team = Team::create(['name' => 'AI Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Scrum App']);
        $project->members()->attach([$manager->id, $member->id]);

        Task::create([
            'team_id' => $team->id,
            'project_id' => $project->id,
            'title' => 'Implement Support Page',
            'status' => Task::STATUS_DONE,
            'priority' => Task::PRIORITY_HIGH,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'completed_at' => now(),
        ]);

        Task::create([
            'team_id' => $team->id,
            'project_id' => $project->id,
            'title' => 'Finish Onboarding Page',
            'status' => Task::STATUS_DOING,
            'priority' => Task::PRIORITY_MEDIUM,
            'assigned_to' => $member->id,
            'created_by' => $manager->id,
            'due_date' => now()->addDays(2)->toDateString(),
        ]);

        Meeting::create([
            'team_id' => $team->id,
            'created_by' => $manager->id,
            'title' => 'Sprint Sync',
            'scheduled_at' => now(),
            'status' => Meeting::STATUS_ENDED,
            'notes' => 'Agreed to complete Gemini AI summary by Friday.',
            'notes_updated_at' => now(),
        ]);

        WeeklyCheckIn::create([
            'team_id' => $team->id,
            'user_id' => $member->id,
            'week_start' => now()->startOfWeek()->toDateString(),
            'completed_work' => 'Finished support tickets.',
            'next_steps' => 'Ship AI updates.',
            'blockers' => 'Need API key in production.',
            'mood_rating' => 4,
        ]);

        return compact('manager', 'member', 'outsider', 'team');
    }

    public function test_home_renders_fallback_summary_when_gemini_key_is_unset(): void
    {
        config()->set('services.gemini.api_key', '');
        ['member' => $member, 'team' => $team] = $this->seedWorkspace();

        $this->actingAs($member)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Member Account')
            ->assertDontSee('Smart Fallback')
            ->assertDontSee('Auto-generated weekly summary')
            ->assertDontSee('My Weekly Summary')
            ->assertDontSee('Team Weekly Summary')
            ->assertSee('aria-label="Refresh summary"', false)
            ->assertSee('Implement Support Page')
            ->assertSee('Finish Onboarding Page')
            ->assertSee('Sprint Sync');

        $this->actingAs($member)
            ->post(route('ai-updates.generate'), ['scope' => 'combined', 'team_id' => $team->id])
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('ai_updates', [
            'scope' => AiUpdate::SCOPE_TEAM,
            'team_id' => $team->id,
            'source' => AiUpdate::SOURCE_FALLBACK,
        ]);
    }

    public function test_gemini_api_generates_and_caches_individual_and_team_summaries(): void
    {
        config()->set('services.gemini.api_key', 'fake-test-key');
        config()->set('services.gemini.model', 'gemini-3.5-flash-lite');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'summary' => 'Strong sprint progress with 1 major feature completed and 1 in flight.',
                                        'highlights' => ['Completed Support Page ahead of deadline.'],
                                        'suggested_next_steps' => ['Finish Onboarding Page before Friday.'],
                                        'risks' => ['Production Gemini API key still pending.'],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        ['manager' => $manager, 'member' => $member, 'outsider' => $outsider, 'team' => $team] = $this->seedWorkspace();

        // Individual Gemini update
        $this->actingAs($member)
            ->post(route('ai-updates.generate'), ['scope' => 'individual'])
            ->assertRedirect(route('home', ['summary_tab' => 'individual']));

        $this->actingAs($member)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('gemini-3.5-flash-lite')
            ->assertDontSee('Gemini AI (')
            ->assertDontSee('Refresh with Gemini AI')
            ->assertSee('Strong sprint progress with 1 major feature completed and 1 in flight.')
            ->assertSee('Completed Support Page ahead of deadline.');

        // Team Gemini update (manager)
        $this->actingAs($manager)
            ->post(route('ai-updates.generate'), ['scope' => 'team', 'team_id' => $team->id])
            ->assertRedirect(route('home', ['summary_tab' => 'team', 'summary_team' => $team->id]));

        // Outsider blocked from generating team summary for another team
        $this->actingAs($outsider)
            ->post(route('ai-updates.generate'), ['scope' => 'team', 'team_id' => $team->id])
            ->assertForbidden();

        // Upsert check: exactly 1 individual row for member & 1 team row for team this week
        $this->assertSame(1, AiUpdate::where('scope', 'individual')->where('user_id', $member->id)->count());
        $this->assertSame(1, AiUpdate::where('scope', 'team')->where('team_id', $team->id)->count());
    }

    public function test_gemini_failure_gracefully_falls_back_to_local_summary(): void
    {
        config()->set('services.gemini.api_key', 'fake-test-key');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota exceeded'], 429),
        ]);

        ['member' => $member] = $this->seedWorkspace();

        $this->actingAs($member)
            ->post(route('ai-updates.generate'), ['scope' => 'individual'])
            ->assertRedirect(route('home', ['summary_tab' => 'individual']));

        $this->assertDatabaseHas('ai_updates', [
            'scope' => AiUpdate::SCOPE_INDIVIDUAL,
            'user_id' => $member->id,
            'source' => AiUpdate::SOURCE_FALLBACK,
        ]);
    }

    public function test_transient_503_retries_and_recovers_with_gemini(): void
    {
        config()->set('services.gemini.api_key', 'fake-test-key');
        config()->set('services.gemini.model', 'gemini-3.5-flash-lite');

        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['error' => ['code' => 503, 'message' => 'High demand']], 503)
            ->push([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'summary' => 'Recovered after transient 503.',
                                        'highlights' => ['Retry succeeded.'],
                                        'suggested_next_steps' => ['Continue sprint.'],
                                        'risks' => [],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200);

        ['member' => $member] = $this->seedWorkspace();

        $this->actingAs($member)
            ->post(route('ai-updates.generate'), ['scope' => 'individual'])
            ->assertRedirect();

        $this->assertDatabaseHas('ai_updates', [
            'scope' => AiUpdate::SCOPE_INDIVIDUAL,
            'user_id' => $member->id,
            'source' => AiUpdate::SOURCE_GEMINI,
            'model' => 'gemini-3.5-flash-lite',
        ]);
    }
}
