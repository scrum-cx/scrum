<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AnalyticsService
{
    /**
     * Whether the tasks table is available for live task-completion analytics.
     */
    public function hasTaskData(): bool
    {
        return Schema::hasTable('tasks');
    }

    /**
     * Build team-scoped analytics for the owning manager.
     *
     * @return array<string, mixed>
     */
    public function buildTeamAnalytics(Team $team, User $manager): array
    {
        $today = Carbon::today();
        $dueSoonLimit = $today->copy()->addDays(7);
        $hasTaskData = $this->hasTaskData();

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        $projects = $team->projects()
            ->with('members:id,name,email')
            ->latest()
            ->get();

        $teamTasks = $hasTaskData
            ? $team->tasks()->with(['project:id,name', 'assignee:id,name'])->get()
            : collect();

        $projectCounts = $this->summarizeProjects($projects, $today, $dueSoonLimit);
        $taskCounts = $this->summarizeTasks($teamTasks, $today);
        $memberRows = $this->buildMemberRows($team, $memberships, $projects, $teamTasks, $today, $hasTaskData);

        $nonOwnerRows = $memberRows->where('is_owner', false);
        $inactiveAlerts = $nonOwnerRows->whereIn('health_status', ['inactive', 'less_active'])->values();

        $activeMemberCount = $memberRows->where('health_status', 'active')->count();
        $totalMembers = $memberRows->count();
        $nonOwnerCount = $nonOwnerRows->count();

        $memberHealthRatio = $totalMembers > 0 ? ($activeMemberCount / $totalMembers) : 1.0;
        $projectHealthRatio = $this->computeOnTimeProjectRatio($projectCounts);
        $healthScore = (int) round(($memberHealthRatio * 0.5 + $projectHealthRatio * 0.5) * 100);

        $trend = $this->buildWeeklyTrend($memberships, $projects, $teamTasks, 8);
        $trendComparison = $this->compareTrendWindows($trend);

        $projectRows = $projects->map(fn (Project $project) => $this->formatProjectRow($project, $team, $today, $dueSoonLimit));

        return [
            'scope' => 'team',
            'has_task_data' => $hasTaskData,
            'generated_at' => now(),
            'team' => $team,
            'manager' => $manager,
            'kpis' => [
                'health_score' => $healthScore,
                'health_label' => $this->healthLabel($healthScore),
                'total_members' => $totalMembers,
                'non_owner_members' => $nonOwnerCount,
                'active_members' => $activeMemberCount,
                'inactive_alerts' => $inactiveAlerts->count(),
                'total_projects' => $projectCounts['total'],
                'active_projects' => $projectCounts['active'],
                'completed_projects' => $projectCounts['completed'],
                'archived_projects' => $projectCounts['archived'],
                'overdue_projects' => $projectCounts['overdue'],
                'due_soon_projects' => $projectCounts['due_soon'],
                'tasks_total' => $taskCounts['total'],
                'tasks_done' => $taskCounts['done'],
                'tasks_remaining' => $taskCounts['remaining'],
                'tasks_overdue' => $taskCounts['overdue'],
                'tasks_completed_this_week' => $taskCounts['completed_this_week'],
            ],
            'project_counts' => $projectCounts,
            'task_counts' => $taskCounts,
            'member_rows' => $memberRows->values(),
            'inactive_alerts' => $inactiveAlerts,
            'project_rows' => $projectRows->values(),
            'trend' => $trend,
            'trend_comparison' => $trendComparison,
        ];
    }

    /**
     * Build company-wide admin analytics across all teams owned by the manager.
     *
     * @return array<string, mixed>
     */
    public function buildCompanyAnalytics(User $manager): array
    {
        $today = Carbon::today();
        $dueSoonLimit = $today->copy()->addDays(7);
        $hasTaskData = $this->hasTaskData();

        $teams = $manager->createdTeams()
            ->with([
                'memberships.user',
                'projects.members:id,name,email',
            ])
            ->latest()
            ->get();

        $teamIds = $teams->pluck('id')->all();
        $allTasks = ($hasTaskData && ! empty($teamIds))
            ? Task::whereIn('team_id', $teamIds)->get()
            : collect();

        $allMemberships = $teams->flatMap(fn (Team $team) => $team->memberships);
        $allProjects = $teams->flatMap(fn (Team $team) => $team->projects);

        $projectCounts = $this->summarizeProjects($allProjects, $today, $dueSoonLimit);
        $taskCounts = $this->summarizeTasks($allTasks, $today);
        $uniqueMemberIds = $allMemberships->pluck('user_id')->unique()->values();

        $teamSummaries = collect();
        $companyInactiveAlerts = collect();
        $companyProjectRows = collect();

        foreach ($teams as $team) {
            $teamTasks = $allTasks->where('team_id', $team->id);
            $memberRows = $this->buildMemberRows($team, $team->memberships, $team->projects, $teamTasks, $today, $hasTaskData);
            $teamProjectCounts = $this->summarizeProjects($team->projects, $today, $dueSoonLimit);
            $teamTaskCounts = $this->summarizeTasks($teamTasks, $today);
            $alerts = $memberRows->where('is_owner', false)->whereIn('health_status', ['inactive', 'less_active'])->values();

            $activeMembers = $memberRows->where('health_status', 'active')->count();
            $totalMembers = $memberRows->count();
            $memberRatio = $totalMembers > 0 ? ($activeMembers / $totalMembers) : 1.0;
            $projectRatio = $this->computeOnTimeProjectRatio($teamProjectCounts);
            $teamScore = (int) round(($memberRatio * 0.5 + $projectRatio * 0.5) * 100);

            $teamSummaries->push([
                'team' => $team,
                'members_count' => $totalMembers,
                'active_members' => $activeMembers,
                'inactive_alerts' => $alerts->count(),
                'total_projects' => $teamProjectCounts['total'],
                'active_projects' => $teamProjectCounts['active'],
                'completed_projects' => $teamProjectCounts['completed'],
                'overdue_projects' => $teamProjectCounts['overdue'],
                'tasks_done' => $teamTaskCounts['done'],
                'tasks_remaining' => $teamTaskCounts['remaining'],
                'health_score' => $teamScore,
                'health_label' => $this->healthLabel($teamScore),
                'health_badge' => $this->healthBadgeClasses($teamScore),
            ]);

            foreach ($alerts as $alert) {
                $companyInactiveAlerts->push(array_merge($alert, [
                    'team' => $team,
                ]));
            }

            foreach ($team->projects as $project) {
                $companyProjectRows->push($this->formatProjectRow($project, $team, $today, $dueSoonLimit));
            }
        }

        $totalTeamMembers = $teamSummaries->sum('members_count');
        $totalActiveMembers = $teamSummaries->sum('active_members');
        $companyMemberRatio = $totalTeamMembers > 0 ? ($totalActiveMembers / $totalTeamMembers) : 1.0;
        $companyProjectRatio = $this->computeOnTimeProjectRatio($projectCounts);
        $companyHealthScore = $teams->isEmpty()
            ? 0
            : (int) round(($companyMemberRatio * 0.5 + $companyProjectRatio * 0.5) * 100);

        $trend = $this->buildWeeklyTrend($allMemberships, $allProjects, $allTasks, 8);
        $trendComparison = $this->compareTrendWindows($trend);

        $workloadRows = $this->buildCompanyWorkloadRows($allMemberships, $allProjects, $allTasks, $today);

        return [
            'scope' => 'company',
            'has_task_data' => $hasTaskData,
            'generated_at' => now(),
            'manager' => $manager,
            'teams' => $teams,
            'kpis' => [
                'health_score' => $companyHealthScore,
                'health_label' => $teams->isEmpty() ? 'No Teams' : $this->healthLabel($companyHealthScore),
                'total_teams' => $teams->count(),
                'unique_members' => $uniqueMemberIds->count(),
                'total_memberships' => $allMemberships->count(),
                'active_memberships' => $totalActiveMembers,
                'inactive_alerts' => $companyInactiveAlerts->count(),
                'total_projects' => $projectCounts['total'],
                'active_projects' => $projectCounts['active'],
                'completed_projects' => $projectCounts['completed'],
                'archived_projects' => $projectCounts['archived'],
                'overdue_projects' => $projectCounts['overdue'],
                'due_soon_projects' => $projectCounts['due_soon'],
                'tasks_total' => $taskCounts['total'],
                'tasks_done' => $taskCounts['done'],
                'tasks_remaining' => $taskCounts['remaining'],
                'tasks_overdue' => $taskCounts['overdue'],
            ],
            'project_counts' => $projectCounts,
            'task_counts' => $taskCounts,
            'team_summaries' => $teamSummaries->sortBy('health_score')->values(),
            'inactive_alerts' => $companyInactiveAlerts->values(),
            'workload_rows' => $workloadRows->values(),
            'project_rows' => $companyProjectRows->sortByDesc(fn (array $row) => $row['priority_rank'])->values(),
            'trend' => $trend,
            'trend_comparison' => $trendComparison,
        ];
    }

    /**
     * Build the Employee Personal Dashboard (Feature #5) for a member.
     * Combines current-team context with tasks and upcoming deadlines across ALL projects.
     *
     * @return array<string, mixed>
     */
    public function buildMemberAnalytics(Team $team, User $member): array
    {
        $today = Carbon::today();
        $dueSoonLimit = $today->copy()->addDays(7);
        $weekStart = Carbon::now()->startOfWeek()->startOfDay();
        $weekEnd = Carbon::now()->endOfWeek()->endOfDay();
        $hasTaskData = $this->hasTaskData();

        $membership = $team->memberships()
            ->where('user_id', $member->id)
            ->first();

        $assignedProjects = $team->projects()
            ->whereHas('members', fn ($q) => $q->where('users.id', $member->id))
            ->with('members:id,name,email')
            ->latest()
            ->get();

        $projectCounts = $this->summarizeProjects($assignedProjects, $today, $dueSoonLimit);
        $allJoinedTeams = $member->joinedTeams()->orderBy('teams.name')->get();
        $allAssignedProjectsCount = $member->projects()->count();

        // All tasks assigned to this member across ALL teams & projects they belong to
        $allMyTasks = $hasTaskData
            ? Task::where('assigned_to', $member->id)
                ->whereIn('team_id', $allJoinedTeams->pluck('id')->all())
                ->with(['team:id,name', 'project:id,name', 'assignee:id,name'])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->latest()
                ->get()
            : collect();

        $taskCounts = $this->summarizeTasks($allMyTasks, $today);

        $myTasksThisWeek = $allMyTasks
            ->filter(fn (Task $task) => $task->due_date && $task->due_date->betweenIncluded($weekStart, $weekEnd))
            ->values();

        $upcomingDeadlines = $allMyTasks
            ->filter(fn (Task $task) => $task->status !== Task::STATUS_DONE && $task->due_date !== null)
            ->sortBy('due_date')
            ->values();

        $personalBoard = [
            Task::STATUS_TODO => $allMyTasks->where('status', Task::STATUS_TODO)->values(),
            Task::STATUS_DOING => $allMyTasks->where('status', Task::STATUS_DOING)->values(),
            Task::STATUS_DONE => $allMyTasks->where('status', Task::STATUS_DONE)->values(),
        ];

        $workloadLevel = $hasTaskData
            ? $this->workloadLevelFromTasks($taskCounts['remaining'])
            : $this->workloadLevel($projectCounts['active']);

        $trend = $this->buildWeeklyTrend(collect(), $assignedProjects, $allMyTasks, 8);
        $trendComparison = $this->compareTrendWindows($trend);

        $projectRows = $assignedProjects->map(fn (Project $project) => $this->formatProjectRow($project, $team, $today, $dueSoonLimit));

        return [
            'scope' => 'member',
            'has_task_data' => $hasTaskData,
            'generated_at' => now(),
            'team' => $team,
            'member' => $member,
            'role' => $membership?->role ?? 'Member',
            'joined_at' => $membership?->joined_at,
            'kpis' => [
                'assigned_projects' => $projectCounts['total'],
                'active_projects' => $projectCounts['active'],
                'completed_projects' => $projectCounts['completed'],
                'archived_projects' => $projectCounts['archived'],
                'overdue_projects' => $projectCounts['overdue'],
                'due_soon_projects' => $projectCounts['due_soon'],
                'joined_teams_total' => $allJoinedTeams->count(),
                'assigned_projects_total' => $allAssignedProjectsCount,
                'workload_level' => $workloadLevel,
                'tasks_total' => $taskCounts['total'],
                'tasks_todo' => $taskCounts['todo'],
                'tasks_doing' => $taskCounts['doing'],
                'tasks_done' => $taskCounts['done'],
                'tasks_remaining' => $taskCounts['remaining'],
                'tasks_overdue' => $taskCounts['overdue'],
                'tasks_this_week' => $myTasksThisWeek->count(),
                'tasks_completed_this_week' => $taskCounts['completed_this_week'],
                'upcoming_deadlines_count' => $upcomingDeadlines->count(),
            ],
            'project_counts' => $projectCounts,
            'task_counts' => $taskCounts,
            'my_tasks_this_week' => $myTasksThisWeek,
            'upcoming_deadlines' => $upcomingDeadlines,
            'personal_board' => $personalBoard,
            'all_my_tasks' => $allMyTasks,
            'project_rows' => $projectRows->values(),
            'trend' => $trend,
            'trend_comparison' => $trendComparison,
        ];
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return array<string, int>
     */
    private function summarizeProjects(Collection $projects, Carbon $today, Carbon $dueSoonLimit): array
    {
        $active = $projects->where('status', Project::STATUS_ACTIVE);

        return [
            'total' => $projects->count(),
            'active' => $active->count(),
            'completed' => $projects->where('status', Project::STATUS_COMPLETED)->count(),
            'archived' => $projects->where('status', Project::STATUS_ARCHIVED)->count(),
            'overdue' => $active->filter(fn (Project $p) => $p->deadline && $p->deadline->lt($today))->count(),
            'due_soon' => $active->filter(fn (Project $p) => $p->deadline && $p->deadline->gte($today) && $p->deadline->lte($dueSoonLimit))->count(),
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return array<string, int>
     */
    private function summarizeTasks(Collection $tasks, Carbon $today): array
    {
        $weekStart = Carbon::now()->startOfWeek()->startOfDay();
        $weekEnd = Carbon::now()->endOfWeek()->endOfDay();

        $todo = $tasks->where('status', Task::STATUS_TODO)->count();
        $doing = $tasks->where('status', Task::STATUS_DOING)->count();
        $done = $tasks->where('status', Task::STATUS_DONE)->count();

        $overdue = $tasks->filter(
            fn (Task $t) => $t->status !== Task::STATUS_DONE && $t->due_date && $t->due_date->lt($today)
        )->count();

        $completedThisWeek = $tasks->filter(
            fn (Task $t) => $t->status === Task::STATUS_DONE && $t->completed_at && $t->completed_at->betweenIncluded($weekStart, $weekEnd)
        )->count();

        return [
            'total' => $tasks->count(),
            'todo' => $todo,
            'doing' => $doing,
            'done' => $done,
            'remaining' => $todo + $doing,
            'overdue' => $overdue,
            'completed_this_week' => $completedThisWeek,
        ];
    }

    /**
     * @param  Collection<int, \App\Models\TeamMember>  $memberships
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Task>  $teamTasks
     * @return Collection<int, array<string, mixed>>
     */
    private function buildMemberRows(
        Team $team,
        Collection $memberships,
        Collection $projects,
        Collection $teamTasks,
        Carbon $today,
        bool $hasTaskData
    ): Collection {
        return $memberships->map(function ($membership) use ($team, $projects, $teamTasks, $today, $hasTaskData) {
            $memberUser = $membership->user;
            $isOwner = (int) $memberUser->id === (int) $team->created_by;

            $assignedProjects = $projects->filter(
                fn (Project $project) => $project->members->contains('id', $memberUser->id)
            );

            $activeCount = $assignedProjects->where('status', Project::STATUS_ACTIVE)->count();
            $completedCount = $assignedProjects->where('status', Project::STATUS_COMPLETED)->count();
            $overdueCount = $assignedProjects
                ->where('status', Project::STATUS_ACTIVE)
                ->filter(fn (Project $p) => $p->deadline && $p->deadline->lt($today))
                ->count();

            $memberTasks = $hasTaskData
                ? $teamTasks->where('assigned_to', $memberUser->id)
                : collect();

            $tasksAssigned = $memberTasks->count();
            $tasksCompleted = $memberTasks->where('status', Task::STATUS_DONE)->count();
            $tasksRemaining = $tasksAssigned - $tasksCompleted;

            $joinedAt = $membership->joined_at ?? $membership->created_at;
            $daysSinceJoin = $joinedAt ? (int) $joinedAt->diffInDays(now()) : 0;

            if ($isOwner) {
                $healthStatus = 'active';
                $healthReason = 'Team owner managing workspace';
            } elseif ($assignedProjects->count() === 0 && $tasksAssigned === 0) {
                $healthStatus = $daysSinceJoin >= 7 ? 'inactive' : 'less_active';
                $healthReason = $daysSinceJoin >= 7
                    ? "Joined {$daysSinceJoin} days ago with no assigned projects"
                    : 'No assigned projects or tasks yet';
            } elseif ($hasTaskData && $tasksAssigned > 0 && $tasksCompleted === 0 && $daysSinceJoin >= 7) {
                $healthStatus = 'less_active';
                $healthReason = "{$tasksRemaining} assigned task(s), none completed yet";
            } elseif ($activeCount === 0 && $completedCount === 0 && $tasksAssigned === 0) {
                $healthStatus = 'less_active';
                $healthReason = 'Only assigned to archived projects';
            } else {
                $healthStatus = 'active';
                $healthReason = $hasTaskData && $tasksAssigned > 0
                    ? "Completed {$tasksCompleted} of {$tasksAssigned} assigned task(s)"
                    : ($overdueCount > 0 ? "Active ({$overdueCount} overdue deadline)" : 'Actively assigned to team projects');
            }

            return [
                'membership_id' => $membership->id,
                'user' => $memberUser,
                'role' => $membership->role,
                'is_owner' => $isOwner,
                'joined_at' => $joinedAt,
                'days_since_join' => $daysSinceJoin,
                'assigned_projects' => $assignedProjects->count(),
                'active_projects' => $activeCount,
                'completed_projects' => $completedCount,
                'overdue_projects' => $overdueCount,
                'workload_level' => $hasTaskData && $tasksAssigned > 0
                    ? $this->workloadLevelFromTasks($tasksRemaining)
                    : $this->workloadLevel($activeCount),
                'health_status' => $healthStatus,
                'health_reason' => $healthReason,
                'tasks_assigned' => $tasksAssigned,
                'tasks_completed' => $tasksCompleted,
                'tasks_remaining' => $tasksRemaining,
            ];
        });
    }

    /**
     * @param  Collection<int, \App\Models\TeamMember>  $allMemberships
     * @param  Collection<int, Project>  $allProjects
     * @param  Collection<int, Task>  $allTasks
     * @return Collection<int, array<string, mixed>>
     */
    private function buildCompanyWorkloadRows(
        Collection $allMemberships,
        Collection $allProjects,
        Collection $allTasks,
        Carbon $today
    ): Collection {
        return $allMemberships
            ->groupBy('user_id')
            ->map(function (Collection $userMemberships) use ($allProjects, $allTasks, $today) {
                $user = $userMemberships->first()->user;
                $assigned = $allProjects->filter(
                    fn (Project $project) => $project->members->contains('id', $user->id)
                );

                $activeCount = $assigned->where('status', Project::STATUS_ACTIVE)->count();
                $completedCount = $assigned->where('status', Project::STATUS_COMPLETED)->count();
                $overdueCount = $assigned
                    ->where('status', Project::STATUS_ACTIVE)
                    ->filter(fn (Project $p) => $p->deadline && $p->deadline->lt($today))
                    ->count();

                $userTasks = $allTasks->where('assigned_to', $user->id);
                $tasksRemaining = $userTasks->where('status', '!=', Task::STATUS_DONE)->count();

                return [
                    'user' => $user,
                    'teams_count' => $userMemberships->pluck('team_id')->unique()->count(),
                    'total_projects' => $assigned->count(),
                    'active_projects' => $activeCount,
                    'completed_projects' => $completedCount,
                    'overdue_projects' => $overdueCount,
                    'tasks_remaining' => $tasksRemaining,
                    'workload_level' => $userTasks->isNotEmpty()
                        ? $this->workloadLevelFromTasks($tasksRemaining)
                        : $this->workloadLevel($activeCount),
                ];
            })
            ->sortByDesc('active_projects');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProjectRow(Project $project, Team $team, Carbon $today, Carbon $dueSoonLimit): array
    {
        $health = match (true) {
            $project->status === Project::STATUS_COMPLETED => 'Completed',
            $project->status === Project::STATUS_ARCHIVED => 'Archived',
            $project->deadline && $project->deadline->lt($today) => 'Overdue',
            $project->deadline && $project->deadline->lte($dueSoonLimit) => 'Due Soon',
            default => 'On Track',
        };

        $healthBadge = match ($health) {
            'Overdue' => 'bg-rose-100 text-rose-700',
            'Due Soon' => 'bg-amber-100 text-amber-800',
            'Completed' => 'bg-emerald-100 text-emerald-700',
            'Archived' => 'bg-slate-200 text-slate-600',
            default => 'bg-teal-100 text-teal-700',
        };

        $priorityRank = match ($health) {
            'Overdue' => 4,
            'Due Soon' => 3,
            'On Track' => 2,
            'Completed' => 1,
            default => 0,
        };

        return [
            'project' => $project,
            'team' => $team,
            'members_count' => $project->members->count(),
            'health' => $health,
            'health_badge' => $healthBadge,
            'priority_rank' => $priorityRank,
        ];
    }

    /**
     * Build 8 weekly activity buckets (oldest to current week).
     *
     * @param  Collection<int, \App\Models\TeamMember>  $memberships
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Task>  $tasks
     * @return array<int, array<string, mixed>>
     */
    private function buildWeeklyTrend(Collection $memberships, Collection $projects, Collection $tasks, int $weeks): array
    {
        $currentWeekStart = Carbon::now()->startOfWeek();
        $buckets = [];

        for ($i = $weeks - 1; $i >= 0; $i--) {
            $start = $currentWeekStart->copy()->subWeeks($i);
            $end = $start->copy()->endOfWeek();

            $createdCount = $projects->filter(
                fn (Project $p) => $p->created_at && $p->created_at->betweenIncluded($start, $end)
            )->count();

            $completedCount = $projects->filter(
                fn (Project $p) => $p->status === Project::STATUS_COMPLETED
                    && $p->updated_at
                    && $p->updated_at->betweenIncluded($start, $end)
            )->count();

            $tasksCompleted = $tasks->filter(
                fn (Task $t) => $t->status === Task::STATUS_DONE
                    && $t->completed_at
                    && $t->completed_at->betweenIncluded($start, $end)
            )->count();

            $joinedCount = $memberships->filter(function ($m) use ($start, $end) {
                $ts = $m->joined_at ?? $m->created_at;

                return $ts && $ts->betweenIncluded($start, $end);
            })->count();

            $buckets[] = [
                'label' => $start->format('M j'),
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
                'projects_created' => $createdCount,
                'projects_completed' => $completedCount,
                'tasks_completed' => $tasksCompleted,
                'members_joined' => $joinedCount,
                'total_activity' => $createdCount + $completedCount + $tasksCompleted + $joinedCount,
            ];
        }

        return $buckets;
    }

    /**
     * @param  array<int, array<string, mixed>>  $trend
     * @return array<string, mixed>
     */
    private function compareTrendWindows(array $trend): array
    {
        $half = (int) floor(count($trend) / 2);
        $previous = array_slice($trend, 0, $half);
        $recent = array_slice($trend, $half);

        $previousTotal = array_sum(array_column($previous, 'total_activity'));
        $recentTotal = array_sum(array_column($recent, 'total_activity'));

        if ($previousTotal === 0 && $recentTotal === 0) {
            return [
                'direction' => 'flat',
                'percent' => null,
                'recent_total' => 0,
                'previous_total' => 0,
                'summary' => 'No activity recorded in the last 8 weeks yet.',
            ];
        }

        if ($previousTotal === 0) {
            return [
                'direction' => 'up',
                'percent' => null,
                'recent_total' => $recentTotal,
                'previous_total' => 0,
                'summary' => "{$recentTotal} activity events in the last 4 weeks (new baseline).",
            ];
        }

        $diff = $recentTotal - $previousTotal;
        $percent = (int) round(($diff / $previousTotal) * 100);
        $direction = $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat');

        $summary = match ($direction) {
            'up' => "Up {$percent}% compared to the previous 4 weeks ({$recentTotal} vs {$previousTotal}).",
            'down' => 'Down ' . abs($percent) . "% compared to the previous 4 weeks ({$recentTotal} vs {$previousTotal}).",
            default => "Steady compared to the previous 4 weeks ({$recentTotal} events).",
        };

        return [
            'direction' => $direction,
            'percent' => $percent,
            'recent_total' => $recentTotal,
            'previous_total' => $previousTotal,
            'summary' => $summary,
        ];
    }

    /**
     * @param  array<string, int>  $projectCounts
     */
    private function computeOnTimeProjectRatio(array $projectCounts): float
    {
        $tracked = $projectCounts['active'] + $projectCounts['completed'];
        if ($tracked === 0) {
            return 1.0;
        }

        $onTime = max(0, $tracked - $projectCounts['overdue']);

        return $onTime / $tracked;
    }

    private function workloadLevel(int $activeProjects): string
    {
        return match (true) {
            $activeProjects === 0 => 'Idle',
            $activeProjects <= 2 => 'Balanced',
            $activeProjects <= 4 => 'Busy',
            default => 'Heavy',
        };
    }

    private function workloadLevelFromTasks(int $remainingTasks): string
    {
        return match (true) {
            $remainingTasks === 0 => 'Clear',
            $remainingTasks <= 3 => 'Balanced',
            $remainingTasks <= 7 => 'Busy',
            default => 'Heavy',
        };
    }

    private function healthLabel(int $score): string
    {
        return match (true) {
            $score >= 80 => 'Healthy',
            $score >= 55 => 'Needs Attention',
            default => 'At Risk',
        };
    }

    private function healthBadgeClasses(int $score): string
    {
        return match (true) {
            $score >= 80 => 'bg-emerald-100 text-emerald-700',
            $score >= 55 => 'bg-amber-100 text-amber-800',
            default => 'bg-rose-100 text-rose-700',
        };
    }
}
