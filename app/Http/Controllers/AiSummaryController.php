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
            'scope' => ['required', 'in:individual,team'],
            'team_id' => ['nullable', 'integer', 'required_if:scope,team'],
        ]);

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
                ? "Team AI summary for \"{$team->name}\" refreshed via Gemini AI."
                : ($hasKey
                    ? "Team summary for \"{$team->name}\" used Smart Fallback because the Gemini API call failed (check storage/logs/laravel.log)."
                    : "Team summary for \"{$team->name}\" refreshed using Smart Fallback (add GEMINI_API_KEY in .env to enable Gemini AI).");

            return redirect()
                ->route('home', ['summary_tab' => 'team', 'summary_team' => $team->id])
                ->with('status', $status);
        }

        $update = $this->aiSummary->generateIndividualUpdate($user);
        $hasKey = filled(config('services.gemini.api_key'));

        $status = $update->isGemini()
            ? 'Your individual weekly summary was refreshed via Gemini AI.'
            : ($hasKey
                ? 'Your individual summary used Smart Fallback because the Gemini API call failed (check storage/logs/laravel.log).'
                : 'Your individual summary was refreshed using Smart Fallback (add GEMINI_API_KEY in .env to enable Gemini AI).');

        return redirect()
            ->route('home', ['summary_tab' => 'individual'])
            ->with('status', $status);
    }
}
