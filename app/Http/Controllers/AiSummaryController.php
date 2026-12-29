<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\AiSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AiSummaryController extends Controller
{
    public function __construct(private readonly AiSummaryService $aiSummary) {}

    public function generate(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'scope' => ['required', 'in:individual,team,combined'],
            'team_id' => ['nullable', 'integer', 'required_if:scope,team'],
        ]);

        if ($validated['scope'] === 'combined') {
            $individualUpdate = $this->aiSummary->generateIndividualUpdate($user);
            $teamUpdate = null;

            $team = null;
            if (! empty($validated['team_id'])) {
                $team = Team::findOrFail((int) $validated['team_id']);
            } else {
                $team = $user->isManager()
                    ? $user->createdTeams()->orderBy('name')->first()
                    : $user->joinedTeams()->orderBy('teams.name')->first();
            }

            if ($team) {
                if ($user->isManager()) {
                    abort_unless($team->isOwnedBy($user), 403);
                } else {
                    abort_unless($team->hasMember($user), 403);
                }

                $teamUpdate = $this->aiSummary->generateTeamUpdate($team, $user);
            }

            $usedGemini = $individualUpdate->isGemini() || ($teamUpdate && $teamUpdate->isGemini());
            $hasKey = filled(config('services.gemini.api_key'));

            $status = $usedGemini
                ? 'Weekly summary refreshed.'
                : ($hasKey
                    ? 'Summary refreshed using fallback data because the AI request failed.'
                    : 'Weekly summary refreshed.');

            return redirect()
                ->route('home')
                ->with('status', $status);
        }

        if ($validated['scope'] === 'team') {
            $team = Team::findOrFail((int) $validated['team_id']);

            if ($user->isManager()) {
                abort_unless($team->isOwnedBy($user), 403);
            } else {
                abort_unless($team->hasMember($user), 403);
            }

            $update = $this->aiSummary->generateTeamUpdate($team, $user);
            $hasKey = filled(config('services.gemini.api_key'));

            $status = $update->isGemini()
                ? "Team summary for \"{$team->name}\" refreshed."
                : ($hasKey
                    ? "Team summary for \"{$team->name}\" used fallback data because the AI request failed."
                    : "Team summary for \"{$team->name}\" refreshed.");

            return redirect()
                ->route('home', ['summary_tab' => 'team', 'summary_team' => $team->id])
                ->with('status', $status);
        }

        $update = $this->aiSummary->generateIndividualUpdate($user);
        $hasKey = filled(config('services.gemini.api_key'));

        $status = $update->isGemini()
            ? 'Your weekly summary was refreshed.'
            : ($hasKey
                ? 'Your summary used fallback data because the AI request failed.'
                : 'Your weekly summary was refreshed.');

        return redirect()
            ->route('home', ['summary_tab' => 'individual'])
            ->with('status', $status);
    }
}
