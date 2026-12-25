<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function show(Request $request, Team $team, Project $project): RedirectResponse
    {
        $user = $request->user();
        abort_unless((int) $project->team_id === (int) $team->id, 404);

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
        } else {
            abort_unless($team->hasMember($user) && $project->hasMember($user), 403);
        }

        session([
            'active_team_id' => $team->id,
            "active_project_team_{$team->id}" => $project->id,
        ]);

        return redirect()->route('teams.show', [
            'team' => $team,
            'project' => $project->id,
        ]);
    }

    public function create(Request $request, Team $team): View
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        return view('projects.create', [
            'user' => $user,
            'team' => $team,
            'memberships' => $memberships,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'deadline' => ['nullable', 'date'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer'],
        ]);

        $project = DB::transaction(function () use ($user, $team, $validated): Project {
            $project = Project::create([
                'team_id' => $team->id,
                'created_by' => $user->id,
                'name' => trim($validated['name']),
                'description' => isset($validated['description']) ? trim($validated['description']) : null,
                'status' => Project::STATUS_ACTIVE,
                'deadline' => $validated['deadline'] ?? null,
            ]);

            $allowedUserIds = $team->memberships()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $selectedIds = collect($validated['member_ids'] ?? $allowedUserIds)
                ->map(fn ($id) => (int) $id)
                ->intersect($allowedUserIds)
                ->push((int) $user->id)
                ->unique()
                ->values()
                ->all();

            $project->members()->sync($selectedIds);

            return $project;
        });

        session([
            'active_team_id' => $team->id,
            "active_project_team_{$team->id}" => $project->id,
        ]);

        return redirect()
            ->route('teams.show', ['team' => $team, 'project' => $project->id])
            ->with('status', "Project \"{$project->name}\" created under {$team->name}.");
    }

    public function settings(Request $request, Team $team, Project $project): View
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);

        $managerTeams = $user->createdTeams()
            ->orderBy('name')
            ->get();

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        $assignedUserIds = $project->members()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('projects.settings', [
            'user' => $user,
            'team' => $team,
            'project' => $project,
            'managerTeams' => $managerTeams,
            'memberships' => $memberships,
            'assignedUserIds' => $assignedUserIds,
        ]);
    }

    public function update(Request $request, Team $team, Project $project): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'deadline' => ['nullable', 'date'],
            'team_id' => [
                'required',
                'integer',
                Rule::exists('teams', 'id')->where(fn ($q) => $q->where('created_by', $user->id)),
            ],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer'],
        ]);

        $targetTeam = Team::findOrFail((int) $validated['team_id']);
        $teamChanged = (int) $targetTeam->id !== (int) $team->id;

        DB::transaction(function () use ($user, $project, $targetTeam, $teamChanged, $validated): void {
            $project->update([
                'name' => trim($validated['name']),
                'description' => isset($validated['description']) ? trim($validated['description']) : null,
                'status' => $validated['status'],
                'deadline' => $validated['deadline'] ?? null,
                'team_id' => $targetTeam->id,
            ]);

            $allowedUserIds = $targetTeam->memberships()
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($teamChanged) {
                // Keep existing project members who also belong to the destination team, plus the owner.
                $existingIds = $project->members()
                    ->pluck('users.id')
                    ->map(fn ($id) => (int) $id);

                $syncedIds = $existingIds
                    ->intersect($allowedUserIds)
                    ->push((int) $user->id)
                    ->unique()
                    ->values()
                    ->all();
            } else {
                $requestedIds = array_key_exists('member_ids', $validated)
                    ? $validated['member_ids']
                    : [];

                $syncedIds = collect($requestedIds)
                    ->map(fn ($id) => (int) $id)
                    ->intersect($allowedUserIds)
                    ->push((int) $user->id)
                    ->unique()
                    ->values()
                    ->all();
            }

            $project->members()->sync($syncedIds);
        });

        session([
            'active_team_id' => $targetTeam->id,
            "active_project_team_{$targetTeam->id}" => $project->id,
        ]);

        if ($teamChanged) {
            session()->forget("active_project_team_{$team->id}");

            return redirect()
                ->route('teams.show', ['team' => $targetTeam, 'project' => $project->id])
                ->with('status', "Project \"{$project->name}\" moved to team \"{$targetTeam->name}\".");
        }

        return redirect()
            ->route('teams.projects.settings', ['team' => $targetTeam, 'project' => $project])
            ->with('status', 'Project settings updated successfully.');
    }

    public function destroy(Request $request, Team $team, Project $project): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManagerProject($user, $team, $project);

        $projectName = $project->name;
        $deletedId = $project->id;

        $project->delete();

        if ((int) session("active_project_team_{$team->id}") === (int) $deletedId) {
            session()->forget("active_project_team_{$team->id}");
        }

        return redirect()
            ->route('teams.show', $team)
            ->with('status', "Project \"{$projectName}\" has been deleted.");
    }

    private function authorizeManagerProject(User $user, Team $team, Project $project): void
    {
        abort_unless((int) $project->team_id === (int) $team->id, 404);
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
    }
}
