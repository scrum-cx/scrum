<?php

namespace App\Http\Middleware;

use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeamIsUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('team');
        $user = $request->user();

        if (! $team instanceof Team || ! $user) {
            return $next($request);
        }

        // Let controllers return 403 for outsiders — never leak lock state to non-members
        $hasAccess = $user->isManager()
            ? $team->isOwnedBy($user)
            : $team->hasMember($user);

        if (! $hasAccess) {
            return $next($request);
        }

        if (! $team->isLocked()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Team \"{$team->name}\" is locked until the manager re-subscribes to Plus.",
            ], 423);
        }

        $unlockedTeam = $user->isManager()
            ? $user->createdTeams()->orderBy('created_at')->orderBy('id')->first()
            : $user->joinedTeams()
                ->with('creator')
                ->orderByPivot('joined_at', 'desc')
                ->get()
                ->first(fn (Team $t) => ! $t->isLocked());

        return response()->view('teams.locked', [
            'user' => $user,
            'team' => $team,
            'isOwner' => $team->isOwnedBy($user),
            'unlockedTeam' => $unlockedTeam,
        ], 423);
    }
}
