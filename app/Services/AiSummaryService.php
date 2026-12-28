<?php

namespace App\Services;

use App\Models\AiUpdate;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklyCheckIn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiSummaryService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function getCachedIndividualUpdate(User $user): ?AiUpdate
    {
        $weekStart = Carbon::now()->startOfWeek()->toDateString();

        return AiUpdate::where('scope', AiUpdate::SCOPE_INDIVIDUAL)
            ->where('user_id', $user->id)
            ->whereDate('week_start', $weekStart)
            ->first();
    }

    public function getCachedTeamUpdate(Team $team): ?AiUpdate
    {
        $weekStart = Carbon::now()->startOfWeek()->toDateString();

        return AiUpdate::where('scope', AiUpdate::SCOPE_TEAM)
            ->where('team_id', $team->id)
            ->whereDate('week_start', $weekStart)
            ->first();
    }

    /**
     * Passive loader for /home: returns cached update or computes a fast local fallback
     * so page loads never block on external network calls or burn Gemini quota.
     */
    public function getOrCreateLocalIndividualUpdate(User $user): AiUpdate
    {
        $cached = $this->getCachedIndividualUpdate($user);
        if ($cached) {
            return $cached;
        }

        $weekStart = Carbon::now()->startOfWeek();
        $weekEnd = Carbon::now()->endOfWeek();
        $context = $this->buildIndividualContext($user, $weekStart, $weekEnd);

        return $this->persistUpdate(
            scope: AiUpdate::SCOPE_INDIVIDUAL,
            userId: $user->id,
            teamId: null,
            weekStart: $weekStart->toDateString(),
            payload: $this->buildFallbackPayload($context, AiUpdate::SCOPE_INDIVIDUAL),
            source: AiUpdate::SOURCE_FALLBACK,
            model: null,
            generatedBy: $user->id
        );
    }

    public function getOrCreateLocalTeamUpdate(Team $team, User $requester): AiUpdate
    {
        $cached = $this->getCachedTeamUpdate($team);
        if ($cached) {
            return $cached;
        }

        $weekStart = Carbon::now()->startOfWeek();
        $weekEnd = Carbon::now()->endOfWeek();
        $context = $this->buildTeamContext($team, $weekStart, $weekEnd);

        return $this->persistUpdate(
            scope: AiUpdate::SCOPE_TEAM,
            userId: null,
            teamId: $team->id,
            weekStart: $weekStart->toDateString(),
            payload: $this->buildFallbackPayload($context, AiUpdate::SCOPE_TEAM),
            source: AiUpdate::SOURCE_FALLBACK,
            model: null,
            generatedBy: $requester->id
        );
    }

    /**
     * Actively generate or refresh an individual weekly summary using Gemini AI (with fallback).
     */
    public function generateIndividualUpdate(User $user): AiUpdate
    {
        $weekStart = Carbon::now()->startOfWeek();
        $weekEnd = Carbon::now()->endOfWeek();
        $context = $this->buildIndividualContext($user, $weekStart, $weekEnd);

        $geminiResult = $this->callGemini($this->buildPrompt($context, AiUpdate::SCOPE_INDIVIDUAL));
        $source = $geminiResult ? AiUpdate::SOURCE_GEMINI : AiUpdate::SOURCE_FALLBACK;
        $model = $geminiResult['model'] ?? null;
        $payload = $geminiResult['payload'] ?? $this->buildFallbackPayload($context, AiUpdate::SCOPE_INDIVIDUAL);

        return $this->persistUpdate(
            scope: AiUpdate::SCOPE_INDIVIDUAL,
            userId: $user->id,
            teamId: null,
            weekStart: $weekStart->toDateString(),
            payload: $payload,
            source: $source,
            model: $model,
            generatedBy: $user->id
        );
    }

    /**
     * Actively generate or refresh a team weekly summary using Gemini AI (with fallback).
     */
    public function generateTeamUpdate(Team $team, User $requester): AiUpdate
    {
        $weekStart = Carbon::now()->startOfWeek();
        $weekEnd = Carbon::now()->endOfWeek();
        $context = $this->buildTeamContext($team, $weekStart, $weekEnd);

        $geminiResult = $this->callGemini($this->buildPrompt($context, AiUpdate::SCOPE_TEAM));
        $source = $geminiResult ? AiUpdate::SOURCE_GEMINI : AiUpdate::SOURCE_FALLBACK;
        $model = $geminiResult['model'] ?? null;
        $payload = $geminiResult['payload'] ?? $this->buildFallbackPayload($context, AiUpdate::SCOPE_TEAM);

        return $this->persistUpdate(
            scope: AiUpdate::SCOPE_TEAM,
            userId: null,
            teamId: $team->id,
            weekStart: $weekStart->toDateString(),
            payload: $payload,
            source: $source,
            model: $model,
            generatedBy: $requester->id
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildIndividualContext(User $user, Carbon $weekStart, Carbon $weekEnd): array
    {
        $today = Carbon::today();

        if ($user->isManager()) {
            $teams = $user->createdTeams()->get(['id', 'name']);
            $teamIds = $teams->pluck('id')->all();
            $tasks = empty($teamIds)
                ? collect()
                : Task::whereIn('team_id', $teamIds)->with(['team:id,name', 'project:id,name', 'assignee:id,name'])->get();
        } else {
            $teams = $user->joinedTeams()->get(['teams.id', 'teams.name']);
            $teamIds = $teams->pluck('id')->all();
            $tasks = empty($teamIds)
                ? collect()
                : Task::where('assigned_to', $user->id)
                    ->whereIn('team_id', $teamIds)
                    ->with(['team:id,name', 'project:id,name'])
                    ->get();
        }

        $completedThisWeek = $tasks->filter(
            fn (Task $t) => $t->status === Task::STATUS_DONE && $t->completed_at && $t->completed_at->betweenIncluded($weekStart, $weekEnd)
        );
        $doing = $tasks->where('status', Task::STATUS_DOING);
        $todo = $tasks->where('status', Task::STATUS_TODO);
        $overdue = $tasks->filter(
            fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->lt($today)
        );
        $dueThisWeek = $tasks->filter(
            fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->betweenIncluded($today, $weekEnd)
        );

        $deadlineItems = $this->notifications->collectDeadlineItems($user);
        $collisions = $this->notifications->detectCollisions($deadlineItems);

        $checkIns = empty($teamIds)
            ? collect()
            : WeeklyCheckIn::where('user_id', $user->id)
                ->whereIn('team_id', $teamIds)
                ->whereDate('week_start', $weekStart->toDateString())
                ->with('team:id,name')
                ->get();

        $meetingNotes = empty($teamIds)
            ? collect()
            : Meeting::whereIn('team_id', $teamIds)
                ->whereNotNull('notes')
                ->where('notes', '!=', '')
                ->latest('notes_updated_at')
                ->limit(5)
                ->get(['id', 'team_id', 'title', 'notes', 'notes_updated_at']);

        return [
            'label' => $user->name . ' (' . $user->roleLabel() . ')',
            'week_range' => $weekStart->format('M j') . ' - ' . $weekEnd->format('M j, Y'),
            'teams_count' => $teams->count(),
            'counts' => [
                'completed_this_week' => $completedThisWeek->count(),
                'doing' => $doing->count(),
                'todo' => $todo->count(),
                'remaining' => $doing->count() + $todo->count(),
                'overdue' => $overdue->count(),
                'due_this_week' => $dueThisWeek->count(),
                'collisions' => $collisions->count(),
            ],
            'completed_titles' => $completedThisWeek->take(8)->map(fn (Task $t) => "{$t->title} ({$t->project?->name})")->values()->all(),
            'doing_titles' => $doing->take(6)->map(fn (Task $t) => "{$t->title} ({$t->project?->name})")->values()->all(),
            'overdue_titles' => $overdue->take(6)->map(fn (Task $t) => "{$t->title} - due {$t->due_date->format('M j')} ({$t->project?->name})")->values()->all(),
            'upcoming_titles' => $dueThisWeek->take(6)->map(fn (Task $t) => "{$t->title} - due {$t->due_date->format('M j')} ({$t->project?->name})")->values()->all(),
            'collision_lines' => $collisions->take(4)->map(fn (array $c) => $c['date']->format('M j') . ': ' . implode(' & ', $c['project_names']))->values()->all(),
            'check_in_next_steps' => $checkIns->pluck('next_steps')->filter()->map(fn ($s) => Str::limit($s, 220))->values()->all(),
            'check_in_blockers' => $checkIns->pluck('blockers')->filter()->map(fn ($s) => Str::limit($s, 220))->values()->all(),
            'meeting_notes' => $meetingNotes->map(fn (Meeting $m) => "{$m->title}: " . Str::limit($m->notes, 260))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildTeamContext(Team $team, Carbon $weekStart, Carbon $weekEnd): array
    {
        $today = Carbon::today();
        $membersCount = $team->memberships()->count();
        $projects = $team->projects()->get(['id', 'name', 'status', 'deadline']);
        $tasks = $team->tasks()->with(['project:id,name', 'assignee:id,name'])->get();

        $completedThisWeek = $tasks->filter(
            fn (Task $t) => $t->status === Task::STATUS_DONE && $t->completed_at && $t->completed_at->betweenIncluded($weekStart, $weekEnd)
        );
        $doing = $tasks->where('status', Task::STATUS_DOING);
        $todo = $tasks->where('status', Task::STATUS_TODO);
        $overdue = $tasks->filter(
            fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->lt($today)
        );
        $dueThisWeek = $tasks->filter(
            fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->betweenIncluded($today, $weekEnd)
        );

        $checkIns = WeeklyCheckIn::where('team_id', $team->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->with('user:id,name')
            ->get();

        $meetingNotes = Meeting::where('team_id', $team->id)
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->latest('notes_updated_at')
            ->limit(5)
            ->get(['id', 'title', 'notes', 'notes_updated_at']);

        return [
            'label' => "Team {$team->name} ({$membersCount} members, {$projects->count()} projects)",
            'week_range' => $weekStart->format('M j') . ' - ' . $weekEnd->format('M j, Y'),
            'teams_count' => 1,
            'counts' => [
                'completed_this_week' => $completedThisWeek->count(),
                'doing' => $doing->count(),
                'todo' => $todo->count(),
                'remaining' => $doing->count() + $todo->count(),
                'overdue' => $overdue->count(),
                'due_this_week' => $dueThisWeek->count(),
                'collisions' => 0,
            ],
            'completed_titles' => $completedThisWeek->take(8)->map(fn (Task $t) => "{$t->title} (" . ($t->assignee?->name ?? 'Unassigned') . ')')->values()->all(),
            'doing_titles' => $doing->take(6)->map(fn (Task $t) => "{$t->title} ({$t->project?->name})")->values()->all(),
            'overdue_titles' => $overdue->take(6)->map(fn (Task $t) => "{$t->title} - due {$t->due_date->format('M j')} ({$t->project?->name})")->values()->all(),
            'upcoming_titles' => $dueThisWeek->take(6)->map(fn (Task $t) => "{$t->title} - due {$t->due_date->format('M j')} ({$t->project?->name})")->values()->all(),
            'collision_lines' => [],
            'check_in_next_steps' => $checkIns->map(fn (WeeklyCheckIn $c) => "{$c->user?->name}: " . Str::limit($c->next_steps, 180))->values()->all(),
            'check_in_blockers' => $checkIns->filter(fn (WeeklyCheckIn $c) => filled($c->blockers))->map(fn (WeeklyCheckIn $c) => "{$c->user?->name}: " . Str::limit($c->blockers, 180))->values()->all(),
            'meeting_notes' => $meetingNotes->map(fn (Meeting $m) => "{$m->title}: " . Str::limit($m->notes, 260))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function buildPrompt(array $context, string $scope): string
    {
        $encoded = json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You are Scrum's concise project management assistant.
Generate a weekly {$scope} update strictly grounded in the JSON workspace data below.
Do NOT invent tasks, people, dates, or meetings that are not in the data.

Return ONLY valid JSON with this exact structure:
{
  "summary": "2-3 sentence executive summary of progress, tasks remaining, and deadline status.",
  "highlights": ["short bullet 1", "short bullet 2"],
  "suggested_next_steps": ["actionable step 1", "actionable step 2", "actionable step 3"],
  "risks": ["deadline alert, blocker, or collision warning"]
}

Keep each bullet under 140 characters. If there is no activity yet, say so clearly and suggest practical first steps.

WORKSPACE DATA:
{$encoded}
PROMPT;
    }

    /**
     * Call Google Gemini REST API with automatic retry on transient 503 spikes
     * and fallback across lightweight Flash models before giving up.
     *
     * @return array{model: string, payload: array{summary: string, highlights: array<int, string>, suggested_next_steps: array<int, string>, risks: array<int, string>}}|null
     */
    private function callGemini(string $prompt): ?array
    {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $configuredModel = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
        $configuredModel = preg_replace('#^models/#', '', $configuredModel) ?: 'gemini-3.5-flash-lite';

        $candidateModels = array_values(array_unique([
            $configuredModel,
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite',
        ]));

        foreach ($candidateModels as $model) {
            $maxAttempts = $model === $configuredModel ? 2 : 1;

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

                try {
                    $response = Http::timeout(25)
                        ->withHeaders([
                            'x-goog-api-key' => $apiKey,
                        ])
                        ->post($endpoint, [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.4,
                                'responseMimeType' => 'application/json',
                            ],
                        ]);

                    if (! $response->successful()) {
                        $status = $response->status();
                        Log::warning('Gemini API returned non-success status for AI summary.', [
                            'status' => $status,
                            'model' => $model,
                            'attempt' => $attempt,
                        ]);

                        if ($status === 503 && $attempt < $maxAttempts) {
                            usleep(800_000);
                            continue;
                        }

                        // Quota/auth error (401/403/429): stop trying further models immediately
                        if (in_array($status, [400, 401, 403, 429], true)) {
                            return null;
                        }

                        break;
                    }

                    $parts = data_get($response->json(), 'candidates.0.content.parts', []);
                    $rawText = '';
                    if (is_array($parts)) {
                        foreach ($parts as $part) {
                            if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) {
                                $rawText = $part['text'];
                            }
                        }
                    }

                    $rawText = trim($rawText);
                    $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawText) ?? $rawText;

                    $decoded = json_decode($rawText, true);
                    if (! is_array($decoded) || empty($decoded['summary']) || ! is_string($decoded['summary'])) {
                        break;
                    }

                    return [
                        'model' => $model,
                        'payload' => [
                            'summary' => trim($decoded['summary']),
                            'highlights' => $this->normalizeStringList($decoded['highlights'] ?? []),
                            'suggested_next_steps' => $this->normalizeStringList($decoded['suggested_next_steps'] ?? []),
                            'risks' => $this->normalizeStringList($decoded['risks'] ?? []),
                        ],
                    ];
                } catch (\Throwable $e) {
                    Log::warning('Gemini API request failed for AI summary.', [
                        'error' => $e->getMessage(),
                        'model' => $model,
                        'attempt' => $attempt,
                    ]);

                    if ($attempt < $maxAttempts) {
                        usleep(600_000);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Deterministic rule-based summary used when GEMINI_API_KEY is unset or unavailable.
     *
     * @param  array<string, mixed>  $context
     * @return array{summary: string, highlights: array<int, string>, suggested_next_steps: array<int, string>, risks: array<int, string>}
     */
    private function buildFallbackPayload(array $context, string $scope): array
    {
        $c = $context['counts'];
        $subject = $scope === AiUpdate::SCOPE_TEAM ? 'This team' : 'You';

        $summary = "{$subject} completed {$c['completed_this_week']} task(s) this week ({$context['week_range']}), "
            . "with {$c['remaining']} task(s) left ({$c['doing']} doing, {$c['todo']} to do)";

        if ($c['overdue'] > 0) {
            $summary .= " and {$c['overdue']} overdue item(s) needing attention.";
        } elseif ($c['due_this_week'] > 0) {
            $summary .= " and {$c['due_this_week']} due before the end of the week.";
        } else {
            $summary .= '.';
        }

        $highlights = [];
        foreach (array_slice($context['completed_titles'], 0, 3) as $title) {
            $highlights[] = "Completed: {$title}";
        }
        foreach (array_slice($context['meeting_notes'], 0, 2) as $note) {
            $highlights[] = "Meeting note — {$note}";
        }
        if (empty($highlights)) {
            $highlights[] = $c['doing'] > 0
                ? "{$c['doing']} task(s) actively in progress right now."
                : 'No completed tasks or meeting notes recorded yet this week.';
        }

        $nextSteps = [];
        foreach (array_slice($context['overdue_titles'], 0, 2) as $title) {
            $nextSteps[] = "Resolve overdue task: {$title}";
        }
        foreach (array_slice($context['upcoming_titles'], 0, 2) as $title) {
            $nextSteps[] = "Prioritize upcoming task: {$title}";
        }
        foreach (array_slice($context['check_in_next_steps'], 0, 2) as $step) {
            $nextSteps[] = "Check-in plan: {$step}";
        }
        if (empty($nextSteps)) {
            $nextSteps[] = $scope === AiUpdate::SCOPE_TEAM
                ? 'Schedule a quick audio sync and assign next sprint tasks.'
                : 'Check your project board and submit this week\'s check-in.';
        }

        $risks = [];
        foreach ($context['collision_lines'] as $line) {
            $risks[] = "Deadline collision across projects — {$line}";
        }
        foreach (array_slice($context['check_in_blockers'], 0, 2) as $blocker) {
            $risks[] = "Reported blocker: {$blocker}";
        }
        if ($c['overdue'] > 0 && empty($risks)) {
            $risks[] = "{$c['overdue']} overdue task(s) should be rescheduled or completed promptly.";
        }

        return [
            'summary' => $summary,
            'highlights' => array_slice($highlights, 0, 5),
            'suggested_next_steps' => array_slice($nextSteps, 0, 5),
            'risks' => array_slice($risks, 0, 4),
        ];
    }

    /**
     * @param  array{summary: string, highlights: array<int, string>, suggested_next_steps: array<int, string>, risks: array<int, string>}  $payload
     */
    private function persistUpdate(
        string $scope,
        ?int $userId,
        ?int $teamId,
        string $weekStart,
        array $payload,
        string $source,
        ?string $model,
        ?int $generatedBy
    ): AiUpdate {
        $existing = AiUpdate::where('scope', $scope)
            ->where('user_id', $userId)
            ->where('team_id', $teamId)
            ->whereDate('week_start', $weekStart)
            ->first();

        $attributes = [
            'summary' => $payload['summary'],
            'highlights' => $payload['highlights'],
            'suggested_next_steps' => $payload['suggested_next_steps'],
            'risks' => $payload['risks'],
            'source' => $source,
            'model' => $model,
            'generated_by' => $generatedBy,
            'generated_at' => now(),
        ];

        if ($existing) {
            $existing->update($attributes);

            return $existing;
        }

        return AiUpdate::create(array_merge([
            'scope' => $scope,
            'user_id' => $userId,
            'team_id' => $teamId,
            'week_start' => $weekStart,
        ], $attributes));
    }

    /**
     * @param  mixed  $items
     * @return array<int, string>
     */
    private function normalizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return collect($items)
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => trim($v))
            ->take(6)
            ->values()
            ->all();
    }
}
