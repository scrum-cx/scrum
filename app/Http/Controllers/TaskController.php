<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function store(Request $request, Team $team, Project $project): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);

        $allowedAssigneeIds = $project->members()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'status' => ['nullable', Rule::in(array_keys(Task::STATUSES))],
            'assigned_to' => ['nullable', 'integer', Rule::in($allowedAssigneeIds)],
            'due_date' => ['nullable', 'date'],
        ]);

        $status = $validated['status'] ?? Task::STATUS_TODO;

        $task = Task::create([
            'team_id' => $team->id,
            'project_id' => $project->id,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'status' => $status,
            'priority' => $validated['priority'] ?? Task::PRIORITY_MEDIUM,
            'assigned_to' => $validated['assigned_to'] ?? null,
            'created_by' => $user->id,
            'due_date' => $validated['due_date'] ?? null,
            'completed_at' => $status === Task::STATUS_DONE ? now() : null,
        ]);

        $notifications = app(NotificationService::class);
        if ($task->assigned_to) {
            $assignee = User::find($task->assigned_to);
            if ($assignee && $assignee->isMember()) {
                $notifications->notifyTaskAssigned($task, $assignee, $user);
                $notifications->syncForUser($assignee, sendEmail: true);
            }
        } elseif ($task->due_date) {
            $projectMembers = $project->members()
                ->where('users.account_type', User::ROLE_MEMBER)
                ->get();

            foreach ($projectMembers as $member) {
                $notifications->syncForUser($member, sendEmail: true);
            }
        }

        return back()->with('status', "Task \"{$task->title}\" added to {$project->name}.");
    }

    public function updateStatus(Request $request, Team $team, Project $project, Task $task): RedirectResponse
    {
        $user = $request->user();
        $this->ensureHierarchy($team, $project, $task);

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
        } else {
            abort_unless($team->hasMember($user) && $project->hasMember($user), 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
        ]);

        $task->markStatus($validated['status']);

        return back()->with('status', "Moved \"{$task->title}\" to {$task->statusLabel()}.");
    }

    public function update(Request $request, Team $team, Project $project, Task $task): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);
        $this->ensureHierarchy($team, $project, $task);

        $allowedAssigneeIds = $project->members()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'priority' => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
            'assigned_to' => ['nullable', 'integer', Rule::in($allowedAssigneeIds)],
            'due_date' => ['nullable', 'date'],
        ]);

        $previousAssigneeId = $task->assigned_to;

        $task->fill([
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'priority' => $validated['priority'],
            'assigned_to' => $validated['assigned_to'] ?? null,
            'due_date' => $validated['due_date'] ?? null,
        ]);
        $task->markStatus($validated['status']);

        $notifications = app(NotificationService::class);
        if ($task->assigned_to) {
            $assignee = User::find($task->assigned_to);
            if ($assignee && $assignee->isMember()) {
                if ((int) $task->assigned_to !== (int) $previousAssigneeId) {
                    $notifications->notifyTaskAssigned($task, $assignee, $user);
                }
                $notifications->syncForUser($assignee, sendEmail: true);
            }
        } elseif ($task->due_date && $task->status !== Task::STATUS_DONE) {
            $projectMembers = $project->members()
                ->where('users.account_type', User::ROLE_MEMBER)
                ->get();

            foreach ($projectMembers as $member) {
                $notifications->syncForUser($member, sendEmail: true);
            }
        }

        return back()->with('status', "Task \"{$task->title}\" updated.");
    }

    public function destroy(Request $request, Team $team, Project $project, Task $task): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);
        $this->ensureHierarchy($team, $project, $task);

        $title = $task->title;
        $task->delete();

        return back()->with('status', "Task \"{$title}\" deleted.");
    }

    private function authorizeManagerProject(User $user, Team $team, Project $project): void
    {
        abort_unless((int) $project->team_id === (int) $team->id, 404);
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
    }

    private function ensureHierarchy(Team $team, Project $project, Task $task): void
    {
        abort_unless(
            (int) $project->team_id === (int) $team->id
                && (int) $task->project_id === (int) $project->id
                && (int) $task->team_id === (int) $team->id,
            404
        );
    }
}
