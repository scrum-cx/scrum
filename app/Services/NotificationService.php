<?php

namespace App\Services;

use App\Mail\DeadlineWarningMail;
use App\Models\AppNotification;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public const UPCOMING_DAYS = 3;

    /**
     * Collect all active deadline items (incomplete tasks + active projects) visible to a user.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function collectDeadlineItems(User $user): Collection
    {
        $items = collect();

        if ($user->isManager()) {
            $teamIds = $user->createdTeams()->pluck('id')->all();
            if (empty($teamIds)) {
                return $items;
            }

            $projects = Project::whereIn('team_id', $teamIds)
                ->where('status', Project::STATUS_ACTIVE)
                ->whereNotNull('deadline')
                ->with('team:id,name')
                ->get();

            $tasks = Task::whereIn('team_id', $teamIds)
                ->where('status', '!=', Task::STATUS_DONE)
                ->whereNotNull('due_date')
                ->with(['team:id,name', 'project:id,name', 'assignee:id,name'])
                ->get();
        } else {
            $joinedTeamIds = $user->joinedTeams()->pluck('teams.id')->all();
            if (empty($joinedTeamIds)) {
                return $items;
            }

            $memberProjectIds = $user->projects()
                ->whereIn('projects.team_id', $joinedTeamIds)
                ->pluck('projects.id')
                ->all();

            $projects = $user->projects()
                ->whereIn('projects.team_id', $joinedTeamIds)
                ->where('projects.status', Project::STATUS_ACTIVE)
                ->whereNotNull('projects.deadline')
                ->with('team:id,name')
                ->get();

            $tasks = Task::whereIn('team_id', $joinedTeamIds)
                ->where('status', '!=', Task::STATUS_DONE)
                ->whereNotNull('due_date')
                ->where(function ($query) use ($user, $memberProjectIds): void {
                    $query->where('assigned_to', $user->id);
                    if (! empty($memberProjectIds)) {
                        $query->orWhere(function ($sub) use ($memberProjectIds): void {
                            $sub->whereNull('assigned_to')
                                ->whereIn('project_id', $memberProjectIds);
                        });
                    }
                })
                ->with(['team:id,name', 'project:id,name'])
                ->get();
        }

        foreach ($projects as $project) {
            $items->push([
                'kind' => 'project',
                'id' => $project->id,
                'title' => $project->name,
                'project_id' => $project->id,
                'project_name' => $project->name,
                'team_id' => $project->team_id,
                'team_name' => $project->team?->name ?? 'Team',
                'due_date' => $project->deadline->copy()->startOfDay(),
                'link_url' => route('teams.show', ['team' => $project->team_id, 'project' => $project->id]),
                'assignee_name' => null,
            ]);
        }

        foreach ($tasks as $task) {
            $items->push([
                'kind' => 'task',
                'id' => $task->id,
                'title' => $task->title,
                'project_id' => $task->project_id,
                'project_name' => $task->project?->name ?? 'Project',
                'team_id' => $task->team_id,
                'team_name' => $task->team?->name ?? 'Team',
                'due_date' => $task->due_date->copy()->startOfDay(),
                'link_url' => $user->isManager()
                    ? route('teams.show', ['team' => $task->team_id, 'project' => $task->project_id])
                    : route('teams.analytics.index', $task->team_id),
                'assignee_name' => $task->assignee?->name,
            ]);
        }

        return $items->sortBy('due_date')->values();
    }

    /**
     * Detect deadline collisions where 2+ distinct projects share the exact same due date.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    public function detectCollisions(Collection $items): Collection
    {
        return $items
            ->groupBy(fn (array $item) => $item['due_date']->format('Y-m-d'))
            ->filter(function (Collection $dateGroup): bool {
                $distinctProjects = $dateGroup->pluck('project_id')->unique();

                return $dateGroup->count() >= 2 && $distinctProjects->count() >= 2;
            })
            ->map(function (Collection $dateGroup, string $dateKey): array {
                $projectIds = $dateGroup->pluck('project_id')->unique()->sort()->values()->all();
                $projectNames = $dateGroup->pluck('project_name')->unique()->values()->all();

                return [
                    'date_key' => $dateKey,
                    'date' => Carbon::parse($dateKey),
                    'project_ids' => $projectIds,
                    'project_names' => $projectNames,
                    'items' => $dateGroup->values(),
                    'is_overdue' => Carbon::parse($dateKey)->lt(Carbon::today()),
                ];
            })
            ->sortBy('date_key')
            ->values();
    }

    /**
     * Generate deduplicated in-app notifications (overdue, upcoming, and cross-project collisions)
     * and optionally send a digest email for newly created / un-emailed alerts.
     *
     * @return array{created: int, emailed: int, collisions: Collection<int, array<string, mixed>>, upcoming: Collection<int, array<string, mixed>>, overdue: Collection<int, array<string, mixed>>}
     */
    public function syncForUser(User $user, bool $sendEmail = false, bool $emailOnNew = false): array
    {
        // Only members receive deadline alerts and emails; managers created the tasks.
        if ($user->isManager()) {
            return [
                'created' => 0,
                'emailed' => 0,
                'collisions' => collect(),
                'upcoming' => collect(),
                'overdue' => collect(),
            ];
        }

        $today = Carbon::today();
        $upcomingLimit = $today->copy()->addDays(self::UPCOMING_DAYS);

        $items = $this->collectDeadlineItems($user);
        $collisions = $this->detectCollisions($items);
        $overdue = $items->filter(fn (array $item) => $item['due_date']->lt($today))->values();
        $upcoming = $items->filter(
            fn (array $item) => $item['due_date']->gte($today) && $item['due_date']->lte($upcomingLimit)
        )->values();

        $createdAlerts = collect();

        // 1. Cross-project deadline collision alerts
        foreach ($collisions as $collision) {
            $hash = md5(implode(',', $collision['project_ids']));
            $dedupeKey = "collision:{$collision['date_key']}:{$hash}";
            $summaryList = $collision['items']
                ->map(fn (array $i) => "{$i['project_name']}: {$i['title']}")
                ->take(4)
                ->implode(' · ');

            $alert = $this->createIfMissing($user, [
                'type' => AppNotification::TYPE_DEADLINE_COLLISION,
                'severity' => AppNotification::SEVERITY_DANGER,
                'title' => count($collision['project_ids']) . ' projects collide on ' . $collision['date']->format('M j, Y'),
                'message' => "{$collision['items']->count()} deadlines fall on the same date across projects ({$summaryList}).",
                'link_url' => route('notifications.index'),
                'dedupe_key' => $dedupeKey,
                'meta' => [
                    'date' => $collision['date_key'],
                    'project_ids' => $collision['project_ids'],
                ],
            ]);

            if ($alert) {
                $createdAlerts->push($alert);
            }
        }

        // 2. Overdue deadline alerts (deduped daily)
        foreach ($overdue as $item) {
            $dedupeKey = "overdue:{$item['kind']}:{$item['id']}:{$today->format('Y-m-d')}";
            $daysLate = (int) $item['due_date']->diffInDays($today);
            $kindLabel = ucfirst($item['kind']);

            $alert = $this->createIfMissing($user, [
                'type' => AppNotification::TYPE_DEADLINE_OVERDUE,
                'severity' => AppNotification::SEVERITY_DANGER,
                'title' => "Overdue {$kindLabel}: {$item['title']}",
                'message' => "{$item['team_name']} · {$item['project_name']} was due {$item['due_date']->format('M j, Y')} ({$daysLate} " . ($daysLate === 1 ? 'day' : 'days') . ' ago).',
                'link_url' => $item['link_url'],
                'dedupe_key' => $dedupeKey,
            ]);

            if ($alert) {
                $createdAlerts->push($alert);
            }
        }

        // 3. Due-today & upcoming deadline alerts (today + next 3 days)
        foreach ($upcoming as $item) {
            $daysLeft = (int) $today->diffInDays($item['due_date']);
            $kindLabel = ucfirst($item['kind']);

            if ($daysLeft === 0) {
                $dedupeKey = "due_today:{$item['kind']}:{$item['id']}:{$today->format('Y-m-d')}";
                $alert = $this->createIfMissing($user, [
                    'type' => AppNotification::TYPE_DEADLINE_UPCOMING,
                    'severity' => AppNotification::SEVERITY_DANGER,
                    'title' => "Due today: {$item['title']}",
                    'message' => "{$item['team_name']} · {$item['project_name']} ({$kindLabel}) is due today ({$item['due_date']->format('M j, Y')}) and is not done yet.",
                    'link_url' => $item['link_url'],
                    'dedupe_key' => $dedupeKey,
                ]);
            } else {
                $dedupeKey = "upcoming:{$item['kind']}:{$item['id']}:{$item['due_date']->format('Y-m-d')}";
                $when = $daysLeft === 1 ? 'tomorrow' : "in {$daysLeft} days";
                $alert = $this->createIfMissing($user, [
                    'type' => AppNotification::TYPE_DEADLINE_UPCOMING,
                    'severity' => AppNotification::SEVERITY_WARNING,
                    'title' => "Due {$when}: {$item['title']}",
                    'message' => "{$item['team_name']} · {$item['project_name']} ({$kindLabel}) is due {$item['due_date']->format('M j, Y')}.",
                    'link_url' => $item['link_url'],
                    'dedupe_key' => $dedupeKey,
                ]);
            }

            if ($alert) {
                $createdAlerts->push($alert);
            }
        }

        $emailedCount = 0;

        if ($sendEmail || ($emailOnNew && $createdAlerts->isNotEmpty())) {
            $toEmail = AppNotification::where('user_id', $user->id)
                ->whereIn('type', [
                    AppNotification::TYPE_DEADLINE_COLLISION,
                    AppNotification::TYPE_DEADLINE_OVERDUE,
                    AppNotification::TYPE_DEADLINE_UPCOMING,
                    AppNotification::TYPE_TASK_ASSIGNED,
                ])
                ->whereNull('emailed_at')
                ->orderByDesc('severity')
                ->get();

            if ($toEmail->isNotEmpty()) {
                try {
                    Mail::to($user->email)->send(new DeadlineWarningMail($user, $toEmail));

                    AppNotification::whereIn('id', $toEmail->pluck('id')->all())
                        ->update(['emailed_at' => now()]);

                    $emailedCount = $toEmail->count();
                } catch (\Throwable $e) {
                    Log::warning('Deadline warning email failed.', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return [
            'created' => $createdAlerts->count(),
            'emailed' => $emailedCount,
            'collisions' => $collisions,
            'upcoming' => $upcoming,
            'overdue' => $overdue,
        ];
    }

    /**
     * Create an immediate in-app notification when a task is assigned to another user.
     */
    public function notifyTaskAssigned(Task $task, User $assignee, User $assigner): void
    {
        if ((int) $assignee->id === (int) $assigner->id || $assignee->isManager()) {
            return;
        }

        $task->loadMissing(['team:id,name', 'project:id,name']);
        $dueText = $task->due_date ? ' (due ' . $task->due_date->format('M j, Y') . ')' : '';

        AppNotification::create([
            'user_id' => $assignee->id,
            'type' => AppNotification::TYPE_TASK_ASSIGNED,
            'severity' => AppNotification::SEVERITY_INFO,
            'title' => "New task assigned: {$task->title}",
            'message' => "{$assigner->name} assigned you a task in {$task->team?->name} · {$task->project?->name}{$dueText}.",
            'link_url' => route('teams.analytics.index', $task->team_id),
            'dedupe_key' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createIfMissing(User $user, array $attributes): ?AppNotification
    {
        $exists = AppNotification::where('user_id', $user->id)
            ->where('dedupe_key', $attributes['dedupe_key'])
            ->exists();

        if ($exists) {
            return null;
        }

        return AppNotification::create(array_merge($attributes, [
            'user_id' => $user->id,
        ]));
    }
}
