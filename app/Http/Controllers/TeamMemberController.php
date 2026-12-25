<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamMemberController extends Controller
{
    public function index(Request $request, Team $team): View
    {
        $user = $request->user();

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
        } else {
            abort_unless($team->hasMember($user), 403);
        }

        session(['active_team_id' => $team->id]);

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        return view('teams.members', [
            'user' => $user,
            'team' => $team,
            'memberships' => $memberships,
            'isOwner' => $user->isManager() && $team->isOwnedBy($user),
        ]);
    }

    public function updateRole(Request $request, Team $team, TeamMember $member): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
        abort_unless((int) $member->team_id === (int) $team->id, 404);

        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60'],
        ]);

        $member->update([
            'role' => trim($validated['role']),
        ]);

        return back()->with('status', "Updated role for {$member->user->name} to \"{$member->role}\".");
    }

    public function destroy(Request $request, Team $team, TeamMember $member): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
        abort_unless((int) $member->team_id === (int) $team->id, 404);

        if ((int) $member->user_id === (int) $team->created_by) {
            return back()->withErrors([
                'member' => 'The team creator cannot be removed from the team.',
            ]);
        }

        $memberName = $member->user->name;
        $memberUserId = $member->user_id;
        $team->projects()->each(fn ($project) => $project->members()->detach($memberUserId));
        $member->delete();

        return back()->with('status', "Removed {$memberName} from the team.");
    }

    public function leave(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();

        if ($team->isOwnedBy($user)) {
            abort(403, 'Team owners cannot leave their own team. Delete the team instead.');
        }

        $membership = $team->memberships()
            ->where('user_id', $user->id)
            ->first();

        abort_unless($membership !== null, 403);

        $teamName = $team->name;
        $teamId = $team->id;

        $team->projects()->each(fn ($project) => $project->members()->detach($user->id));
        $membership->delete();

        if ((int) session('active_team_id') === (int) $teamId) {
            session()->forget('active_team_id');
        }
        session()->forget("active_project_team_{$teamId}");

        return redirect()
            ->route('teams.index')
            ->with('status', "You have left \"{$teamName}\".");
    }
}
