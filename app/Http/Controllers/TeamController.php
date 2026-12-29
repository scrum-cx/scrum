<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $teams = $this->userTeams($user);

        $requestedTeamId = $request->query('team');
        $currentTeam = null;

        if ($requestedTeamId !== null) {
            $currentTeam = $teams->firstWhere('id', (int) $requestedTeamId);
        }

        if (! $currentTeam && session()->has('active_team_id')) {
            $candidate = $teams->firstWhere('id', (int) session('active_team_id'));
            if ($candidate && ! $candidate->isLocked()) {
                $currentTeam = $candidate;
            }
        }

        if (! $currentTeam) {
            $currentTeam = $teams->first(fn (Team $t) => ! $t->isLocked()) ?? $teams->first();
        }

        if ($currentTeam) {
            session(['active_team_id' => $currentTeam->id]);
        }

        return $this->renderTeamView($request, $user, $teams, $currentTeam);
    }

    public function show(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        session(['active_team_id' => $team->id]);

        $teams = $this->userTeams($user);
        $currentTeam = $teams->firstWhere('id', $team->id) ?? $team->loadCount('memberships');

        return $this->renderTeamView($request, $user, $teams, $currentTeam);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        $activeTeam = $this->resolveBackTeam($user);
        $ownedTeamsCount = $user->createdTeams()->count();

        return view('teams.create', [
            'user' => $user,
            'backTeam' => $activeTeam,
            'ownedTeamsCount' => $ownedTeamsCount,
            'canCreateTeam' => $user->canCreateTeam($ownedTeamsCount),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        if (! $user->canCreateTeam()) {
            return redirect()
                ->route('teams.create')
                ->withErrors(['plan' => 'The Free tier allows only 1 team. Upgrade to the Plus plan under Profile Settings to create more teams.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $team = DB::transaction(function () use ($user, $validated): Team {
            $team = Team::create([
                'name' => trim($validated['name']),
                'created_by' => $user->id,
            ]);

            TeamMember::create([
                'team_id' => $team->id,
                'user_id' => $user->id,
                'role' => 'Manager',
                'joined_at' => now(),
            ]);

            return $team;
        });

        session(['active_team_id' => $team->id]);

        return redirect()
            ->route('teams.show', $team)
            ->with('status', "Team \"{$team->name}\" created successfully. Share the invite link below with your members.")
            ->with('new_invite_url', $team->inviteUrl());
    }

    public function settings(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        session(['active_team_id' => $team->id]);

        if ($user->isManager() && $team->isOwnedBy($user)) {
            $memberships = $team->memberships()
                ->with('user')
                ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
                ->orderBy('joined_at')
                ->get();

            return view('teams.settings-manager', [
                'user' => $user,
                'team' => $team,
                'memberships' => $memberships,
            ]);
        }

        $membership = $team->memberships()
            ->where('user_id', $user->id)
            ->first();

        return view('teams.settings-member', [
            'user' => $user,
            'team' => $team,
            'membership' => $membership,
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $team->update([
            'name' => trim($validated['name']),
        ]);

        return back()->with('status', 'Team name updated successfully.');
    }

    public function regenerateInvite(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);

        $team->update([
            'invite_code' => Team::generateUniqueInviteCode(),
        ]);

        return back()->with('status', 'A new invite link has been generated. The previous link is no longer valid.');
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);

        $teamName = $team->name;
        $deletedId = $team->id;

        $team->delete();

        if ((int) session('active_team_id') === (int) $deletedId) {
            session()->forget('active_team_id');
        }

        return redirect()
            ->route('teams.index')
            ->with('status', "Team \"{$teamName}\" has been deleted.");
    }

    private function userTeams(User $user): Collection
    {
        if ($user->isManager()) {
            return $user->createdTeams()
                ->with('creator')
                ->withCount('memberships')
                ->latest()
                ->get();
        }

        return $user->joinedTeams()
            ->with('creator')
            ->withCount('memberships')
            ->orderByPivot('joined_at', 'desc')
            ->get();
    }

    private function renderTeamView(Request $request, User $user, Collection $teams, ?Team $currentTeam): View
    {
        $projects = collect();
        $currentProject = null;

        if ($currentTeam) {
            $projects = $this->teamProjectsForUser($user, $currentTeam);

            $requestedProjectId = $request->query('project');
            if ($requestedProjectId !== null) {
                $currentProject = $projects->firstWhere('id', (int) $requestedProjectId);
            }

            if (! $currentProject && session()->has("active_project_team_{$currentTeam->id}")) {
                $currentProject = $projects->firstWhere('id', (int) session("active_project_team_{$currentTeam->id}"));
            }

            if (! $currentProject) {
                $currentProject = $projects->first();
            }

            if ($currentProject) {
                session(["active_project_team_{$currentTeam->id}" => $currentProject->id]);
            }
        }

        $view = $user->isManager() ? 'teams.manager' : 'teams.member';

        $projectTasks = collect();
        $assignableMembers = collect();

        if ($currentProject) {
            $projectTasks = $currentProject->tasks()
                ->with(['assignee:id,name,email'])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->latest()
                ->get();

            $assignableMembers = $currentProject->members()
                ->select('users.id', 'users.name', 'users.email')
                ->orderBy('users.name')
                ->get();
        }

        $sidebarTeamMessages = collect();
        $sidebarDmPreviews = collect();
        $ongoingMeeting = null;

        if ($currentTeam) {
            $ongoingMeeting = $currentTeam->meetings()
                ->where('status', 'ongoing')
                ->latest('started_at')
                ->first();

            $sidebarTeamMessages = $currentTeam->messages()
                ->whereNull('recipient_id')
                ->with(['sender:id,name', 'poll'])
                ->latest('id')
                ->limit(3)
                ->get();

            $sidebarDmPreviews = $currentTeam->messages()
                ->whereNotNull('recipient_id')
                ->where(function ($query) use ($user): void {
                    $query->where('recipient_id', $user->id)
                        ->orWhere('sender_id', $user->id);
                })
                ->with(['sender:id,name', 'recipient:id,name', 'poll'])
                ->latest('id')
                ->get()
                ->unique(fn ($msg) => (int) $msg->sender_id === (int) $user->id ? (int) $msg->recipient_id : (int) $msg->sender_id)
                ->take(3)
                ->values();
        }

        return view($view, [
            'user' => $user,
            'teams' => $teams,
            'currentTeam' => $currentTeam,
            'projects' => $projects,
            'currentProject' => $currentProject,
            'projectTasks' => $projectTasks,
            'assignableMembers' => $assignableMembers,
            'sidebarTeamMessages' => $sidebarTeamMessages,
            'sidebarDmPreviews' => $sidebarDmPreviews,
            'ongoingMeeting' => $ongoingMeeting,
        ]);
    }

    private function teamProjectsForUser(User $user, Team $team): Collection
    {
        $query = $team->projects()
            ->withCount('members')
            ->latest();

        if (! $user->isManager()) {
            $query->whereHas('members', fn ($q) => $q->where('users.id', $user->id));
        }

        return $query->get();
    }

    private function authorizeTeamAccess(User $user, Team $team): void
    {
        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);

            return;
        }

        abort_unless($team->hasMember($user), 403);
    }

    private function resolveBackTeam(User $user): ?Team
    {
        $teams = $this->userTeams($user);
        if (session()->has('active_team_id')) {
            $active = $teams->firstWhere('id', (int) session('active_team_id'));
            if ($active && ! $active->isLocked()) {
                return $active;
            }
        }

        return $teams->first(fn (Team $t) => ! $t->isLocked()) ?? $teams->first();
    }
}
