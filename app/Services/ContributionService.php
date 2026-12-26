<?php

namespace App\Services;

use App\Models\Message;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ContributionService
{
    public const WEIGHT_HIGH = 5.0;

    public const WEIGHT_MEDIUM = 3.0;

    public const WEIGHT_LOW = 1.0;

    public const WEIGHT_DOING = 1.0;

    public const WEIGHT_ON_TIME_BONUS = 1.0;

    public const WEIGHT_TEAM_MESSAGE = 0.5;

    public const MAX_MESSAGE_POINTS = 10.0;

    /**
     * Build contribution tracking and project progress report for a team (optionally filtered to one project).
     *
     * @return array<string, mixed>
     */
    public function buildReport(Team $team, ?Project $selectedProject = null): array
    {
        $today = Carbon::today();

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        $allProjects = $team->projects()
            ->with(['members:id,name,email', 'tasks'])
            ->latest()
            ->get();

        $scopedProjects = $selectedProject
            ? $allProjects->where('id', $selectedProject->id)->values()
            : $allProjects;

        $scopedProjectIds = $scopedProjects->pluck('id')->all();

        $scopedTasks = empty($scopedProjectIds)
            ? collect()
            : Task::whereIn('project_id', $scopedProjectIds)
                ->with(['project:id,name', 'assignee:id,name'])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->get();

        // Only team group chat messages (recipient_id NULL) count toward collaboration score.
        $teamMessageCounts = Message::where('team_id', $team->id)
            ->whereNull('recipient_id')
            ->selectRaw('sender_id, COUNT(*) as total')
            ->groupBy('sender_id')
            ->pluck('total', 'sender_id');

        $projectProgress = $this->buildProjectProgress($scopedProjects, $today);
        $memberScores = $this->buildMemberScores($team, $memberships, $scopedProjects, $scopedTasks, $teamMessageCounts, $selectedProject !== null);

        $totalTasks = $scopedTasks->count();
        $doneTasks = $scopedTasks->where('status', Task::STATUS_DONE)->count();
        $doingTasks = $scopedTasks->where('status', Task::STATUS_DOING)->count();
        $todoTasks = $scopedTasks->where('status', Task::STATUS_TODO)->count();
        $overdueTasks = $scopedTasks->filter(fn (Task $t) => $t->isOverdue())->count();
        $unassignedTasks = $scopedTasks->whereNull('assigned_to')->count();

        $overallProgressPercent = $totalTasks > 0
            ? (int) round(($doneTasks / $totalTasks) * 100)
            : ($scopedProjects->isNotEmpty() && $scopedProjects->every(fn (Project $p) => $p->status === Project::STATUS_COMPLETED) ? 100 : 0);

        $topContributor = $memberScores->first(fn (array $row) => $row['score_points'] > 0);
        $activeContributors = $memberScores->where('score_points', '>', 0)->count();

        return [
            'generated_at' => now(),
            'team' => $team,
            'selected_project' => $selectedProject,
            'all_projects' => $allProjects,
            'kpis' => [
                'overall_progress_percent' => $overallProgressPercent,
                'total_projects' => $scopedProjects->count(),
                'total_tasks' => $totalTasks,
                'done_tasks' => $doneTasks,
                'doing_tasks' => $doingTasks,
                'todo_tasks' => $todoTasks,
                'remaining_tasks' => $doingTasks + $todoTasks,
                'overdue_tasks' => $overdueTasks,
                'unassigned_tasks' => $unassignedTasks,
                'total_members' => $memberScores->count(),
                'active_contributors' => $activeContributors,
                'total_points' => round((float) $memberScores->sum('score_points'), 1),
                'top_contributor' => $topContributor,
            ],
            'project_progress' => $projectProgress,
            'member_scores' => $memberScores,
            'formula' => [
                'high' => self::WEIGHT_HIGH,
                'medium' => self::WEIGHT_MEDIUM,
                'low' => self::WEIGHT_LOW,
                'doing' => self::WEIGHT_DOING,
                'on_time_bonus' => self::WEIGHT_ON_TIME_BONUS,
                'message' => self::WEIGHT_TEAM_MESSAGE,
                'message_cap' => self::MAX_MESSAGE_POINTS,
            ],
        ];
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, array<string, mixed>>
     */
    private function buildProjectProgress(Collection $projects, Carbon $today): Collection
    {
        return $projects->map(function (Project $project) use ($today): array {
            $tasks = $project->tasks;
            $total = $tasks->count();
            $done = $tasks->where('status', Task::STATUS_DONE)->count();
            $doing = $tasks->where('status', Task::STATUS_DOING)->count();
            $todo = $tasks->where('status', Task::STATUS_TODO)->count();
            $overdue = $tasks->filter(
                fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->lt($today)
            )->count();

            $progressPercent = $total > 0
                ? (int) round(($done / $total) * 100)
                : ($project->status === Project::STATUS_COMPLETED ? 100 : 0);

            return [
                'project' => $project,
                'members_count' => $project->members->count(),
                'total_tasks' => $total,
                'done_tasks' => $done,
                'doing_tasks' => $doing,
                'todo_tasks' => $todo,
                'remaining_tasks' => $doing + $todo,
                'overdue_tasks' => $overdue,
                'progress_percent' => $progressPercent,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, \App\Models\TeamMember>  $memberships
     * @param  Collection<int, Project>  $scopedProjects
     * @param  Collection<int, Task>  $scopedTasks
     * @param  Collection<int|string, int|string>  $teamMessageCounts
     * @return Collection<int, array<string, mixed>>
     */
    private function buildMemberScores(
        Team $team,
        Collection $memberships,
        Collection $scopedProjects,
        Collection $scopedTasks,
        Collection $teamMessageCounts,
        bool $isProjectFiltered
    ): Collection {
        $rows = $memberships->map(function ($membership) use ($team, $scopedProjects, $scopedTasks, $teamMessageCounts, $isProjectFiltered): array {
            $user = $membership->user;
            $isOwner = (int) $user->id === (int) $team->created_by;

            $userTasks = $scopedTasks->where('assigned_to', $user->id)->values();
            $completedTasks = $userTasks->where('status', Task::STATUS_DONE)->values();
            $doingTasks = $userTasks->where('status', Task::STATUS_DOING)->values();
            $todoTasks = $userTasks->where('status', Task::STATUS_TODO)->values();
            $remainingTasks = $userTasks->where('status', '!=', Task::STATUS_DONE)->values();

            $taskPoints = 0.0;
            $onTimeCount = 0;

            foreach ($completedTasks as $task) {
                $taskPoints += match ($task->priority) {
                    Task::PRIORITY_HIGH => self::WEIGHT_HIGH,
                    Task::PRIORITY_LOW => self::WEIGHT_LOW,
                    default => self::WEIGHT_MEDIUM,
                };

                if ($task->due_date && $task->completed_at && $task->completed_at->copy()->startOfDay()->lte($task->due_date)) {
                    $taskPoints += self::WEIGHT_ON_TIME_BONUS;
                    $onTimeCount++;
                }
            }

            $doingPoints = $doingTasks->count() * self::WEIGHT_DOING;

            // Count team-channel messages only in team-wide view (avoid misattributing chat to a single project).
            $messagesCount = $isProjectFiltered ? 0 : (int) ($teamMessageCounts[$user->id] ?? 0);
            $messagePoints = min(self::MAX_MESSAGE_POINTS, $messagesCount * self::WEIGHT_TEAM_MESSAGE);

            $totalPoints = round($taskPoints + $doingPoints + $messagePoints, 1);

            $assignedProjectsCount = $scopedProjects->filter(
                fn (Project $p) => $p->members->contains('id', $user->id)
            )->count();

            return [
                'user' => $user,
                'role' => $membership->role,
                'is_owner' => $isOwner,
                'assigned_projects_count' => $assignedProjectsCount,
                'tasks_assigned' => $userTasks->count(),
                'tasks_done' => $completedTasks->count(),
                'tasks_doing' => $doingTasks->count(),
                'tasks_todo' => $todoTasks->count(),
                'tasks_remaining' => $remainingTasks->count(),
                'on_time_count' => $onTimeCount,
                'team_messages_count' => $messagesCount,
                'task_points' => round($taskPoints + $doingPoints, 1),
                'message_points' => round($messagePoints, 1),
                'score_points' => $totalPoints,
                'contribution_percent' => 0.0,
                'completed_tasks' => $completedTasks,
                'remaining_tasks' => $remainingTasks,
            ];
        });

        $grandTotal = (float) $rows->sum('score_points');

        return $rows
            ->map(function (array $row) use ($grandTotal): array {
                $row['contribution_percent'] = $grandTotal > 0
                    ? round(($row['score_points'] / $grandTotal) * 100, 1)
                    : 0.0;

                return $row;
            })
            ->sortByDesc('score_points')
            ->values();
    }
}
