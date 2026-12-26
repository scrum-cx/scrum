<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\ContributionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContributionController extends Controller
{
    public function __construct(private readonly ContributionService $contributions) {}

    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $selectedProject = $this->resolveSelectedProject($request, $team);
        $report = $this->contributions->buildReport($team, $selectedProject);

        return view('contributions.index', [
            'user' => $user,
            'team' => $team,
            'report' => $report,
        ]);
    }

    public function printView(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $selectedProject = $this->resolveSelectedProject($request, $team);
        $report = $this->contributions->buildReport($team, $selectedProject);

        return view('contributions.print', [
            'user' => $user,
            'team' => $team,
            'report' => $report,
            'backUrl' => route('teams.contributions.index', array_filter([
                'team' => $team,
                'project' => $selectedProject?->id,
            ])),
        ]);
    }

    private function resolveSelectedProject(Request $request, Team $team): ?Project
    {
        $projectId = $request->query('project');
        if ($projectId === null || $projectId === '') {
            return null;
        }

        $project = Project::where('id', (int) $projectId)
            ->where('team_id', $team->id)
            ->first();

        abort_unless($project !== null, 404);

        return $project;
    }

    private function authorizeTeamAccess(User $user, Team $team): void
    {
        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);

            return;
        }

        abort_unless($team->hasMember($user), 403);
    }
}
