<?php

namespace App\Http\Controllers;

use App\Services\AiSummaryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(private readonly AiSummaryService $aiSummary) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $teams = $user->isManager()
            ? $user->createdTeams()->orderBy('name')->get(['id', 'name'])
            : $user->joinedTeams()->orderBy('teams.name')->get(['teams.id', 'teams.name']);

        $summaryTab = $request->query('summary_tab') === 'team' ? 'team' : 'individual';
        $requestedTeamId = $request->query('summary_team');

        $selectedTeam = $requestedTeamId !== null
            ? $teams->firstWhere('id', (int) $requestedTeamId)
            : $teams->first();
        $selectedTeam ??= $teams->first();

        $individualUpdate = $this->aiSummary->getOrCreateLocalIndividualUpdate($user);
        $teamUpdate = $selectedTeam
            ? $this->aiSummary->getOrCreateLocalTeamUpdate($selectedTeam, $user)
            : null;

        return view('home.index', [
            'user' => $user,
            'teams' => $teams,
            'summaryTab' => $summaryTab,
            'selectedTeam' => $selectedTeam,
            'individualUpdate' => $individualUpdate,
            'teamUpdate' => $teamUpdate,
            'geminiConfigured' => filled(config('services.gemini.api_key')),
        ]);
    }
}
