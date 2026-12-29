<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamInviteController extends Controller
{
    public function showJoinForm(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isMember(), 403);

        $backTeam = null;
        if (session()->has('active_team_id')) {
            $backTeam = $user->joinedTeams()->where('teams.id', (int) session('active_team_id'))->first();
        }
        $backTeam ??= $user->joinedTeams()->orderByPivot('joined_at', 'desc')->first();

        return view('teams.join', [
            'user' => $user,
            'backTeam' => $backTeam,
        ]);
    }

    public function join(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isMember(), 403);

        $validated = $request->validate([
            'invite_link' => ['required', 'string', 'max:500'],
        ]);

        $code = Team::extractInviteCode($validated['invite_link']);
        $team = $code !== '' ? Team::where('invite_code', $code)->first() : null;

        if (! $team) {
            return back()
                ->withErrors(['invite_link' => 'Invalid invite link. Please check the link and try again.'])
                ->withInput();
        }

        return $this->attachMemberAndRedirect($user, $team);
    }

    public function showByToken(Request $request, string $token): View
    {
        $user = $request->user();
        $team = Team::with('creator')->withCount('memberships')->where('invite_code', $token)->first();

        $alreadyMember = $team ? $team->hasMember($user) : false;

        return view('teams.invite', [
            'user' => $user,
            'token' => $token,
            'team' => $team,
            'alreadyMember' => $alreadyMember,
        ]);
    }

    public function acceptByToken(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        if ($user->isManager()) {
            return back()->withErrors([
                'invite' => 'Manager accounts create teams and cannot join teams via invite link. Please sign in with a Member account.',
            ]);
        }

        $team = Team::where('invite_code', $token)->first();

        if (! $team) {
            return back()->withErrors([
                'invite' => 'Invalid or expired invite link.',
            ]);
        }

        return $this->attachMemberAndRedirect($user, $team);
    }

    private function attachMemberAndRedirect($user, Team $team): RedirectResponse
    {
        if ($team->isLocked()) {
            return redirect()
                ->route('teams.join')
                ->withErrors(['invite_link' => "Team \"{$team->name}\" is currently locked until the manager re-subscribes to Plus."]);
        }

        $alreadyJoined = $team->memberships()
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyJoined) {
            session(['active_team_id' => $team->id]);

            return redirect()
                ->route('teams.show', $team)
                ->with('status', "You are already a member of \"{$team->name}\".");
        }

        TeamMember::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role' => 'Member',
            'joined_at' => now(),
        ]);

        session(['active_team_id' => $team->id]);

        return redirect()
            ->route('teams.show', $team)
            ->with('status', "Welcome! You joined \"{$team->name}\".");
    }
}
