<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function index(Request $request, Team $team): View
    {
        $user = $request->user();

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
            session(['active_team_id' => $team->id]);

            $report = $this->analytics->buildTeamAnalytics($team, $user);

            return view('analytics.manager', [
                'user' => $user,
                'team' => $team,
                'report' => $report,
            ]);
        }

        abort_unless($team->hasMember($user), 403);
        session(['active_team_id' => $team->id]);

        $report = $this->analytics->buildMemberAnalytics($team, $user);

        return view('analytics.member', [
            'user' => $user,
            'team' => $team,
            'report' => $report,
        ]);
    }

    public function company(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        $report = $this->analytics->buildCompanyAnalytics($user);
        $backTeam = $this->resolveBackTeam($user);

        return view('analytics.company', [
            'user' => $user,
            'backTeam' => $backTeam,
            'report' => $report,
        ]);
    }

    public function exportCsv(Request $request, Team $team): StreamedResponse
    {
        $user = $request->user();

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
            $report = $this->analytics->buildTeamAnalytics($team, $user);
            $filename = 'analytics-team-' . Str::slug($team->name) . '-' . now()->format('Y-m-d') . '.csv';

            return $this->streamCsv($filename, function ($out) use ($team, $report): void {
                fputcsv($out, ['Scrum Team Analytics Report']);
                fputcsv($out, ['Team', $team->name]);
                fputcsv($out, ['Generated At', $report['generated_at']->format('Y-m-d H:i')]);
                fputcsv($out, ['Health Score', $report['kpis']['health_score'] . '% (' . $report['kpis']['health_label'] . ')']);
                fputcsv($out, []);

                fputcsv($out, ['MEMBER HEALTH & WORKLOAD']);
                fputcsv($out, ['Name', 'Email', 'Role', 'Status', 'Workload', 'Tasks Done', 'Tasks Left', 'Assigned Projects', 'Active Projects', 'Completed Projects', 'Overdue Projects', 'Reason']);
                foreach ($report['member_rows'] as $row) {
                    fputcsv($out, [
                        $row['user']->name,
                        $row['user']->email,
                        $row['role'],
                        ucfirst(str_replace('_', ' ', $row['health_status'])),
                        $row['workload_level'],
                        $row['tasks_completed'],
                        $row['tasks_remaining'],
                        $row['assigned_projects'],
                        $row['active_projects'],
                        $row['completed_projects'],
                        $row['overdue_projects'],
                        $row['health_reason'],
                    ]);
                }

                fputcsv($out, []);
                fputcsv($out, ['PROJECT HEALTH']);
                fputcsv($out, ['Project', 'Status', 'Health', 'Members', 'Deadline']);
                foreach ($report['project_rows'] as $row) {
                    fputcsv($out, [
                        $row['project']->name,
                        $row['project']->statusLabel(),
                        $row['health'],
                        $row['members_count'],
                        $row['project']->deadline?->format('Y-m-d') ?? 'No deadline',
                    ]);
                }

                fputcsv($out, []);
                fputcsv($out, ['WEEKLY PRODUCTIVITY TREND']);
                fputcsv($out, ['Week Starting', 'Projects Created', 'Projects Completed', 'Members Joined', 'Total Activity']);
                foreach ($report['trend'] as $bucket) {
                    fputcsv($out, [
                        $bucket['start'],
                        $bucket['projects_created'],
                        $bucket['projects_completed'],
                        $bucket['members_joined'],
                        $bucket['total_activity'],
                    ]);
                }
            });
        }

        abort_unless($team->hasMember($user), 403);
        $report = $this->analytics->buildMemberAnalytics($team, $user);
        $filename = 'analytics-member-' . Str::slug($team->name) . '-' . now()->format('Y-m-d') . '.csv';

        return $this->streamCsv($filename, function ($out) use ($team, $user, $report): void {
            fputcsv($out, ['Scrum Personal Analytics Report']);
            fputcsv($out, ['Team', $team->name]);
            fputcsv($out, ['Member', $user->name]);
            fputcsv($out, ['Role', $report['role']]);
            fputcsv($out, ['Workload Level', $report['kpis']['workload_level']]);
            fputcsv($out, ['Generated At', $report['generated_at']->format('Y-m-d H:i')]);
            fputcsv($out, []);

            fputcsv($out, ['ASSIGNED PROJECTS']);
            fputcsv($out, ['Project', 'Status', 'Health', 'Deadline']);
            foreach ($report['project_rows'] as $row) {
                fputcsv($out, [
                    $row['project']->name,
                    $row['project']->statusLabel(),
                    $row['health'],
                    $row['project']->deadline?->format('Y-m-d') ?? 'No deadline',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['MY TASKS (ALL TEAMS & PROJECTS)']);
            fputcsv($out, ['Task', 'Team', 'Project', 'Status', 'Priority', 'Due Date']);
            foreach ($report['all_my_tasks'] as $task) {
                fputcsv($out, [
                    $task->title,
                    $task->team?->name ?? '',
                    $task->project?->name ?? '',
                    $task->statusLabel(),
                    $task->priorityLabel(),
                    $task->due_date?->format('Y-m-d') ?? 'No deadline',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['WEEKLY CONTRIBUTION TREND']);
            fputcsv($out, ['Week Starting', 'Tasks Completed', 'Projects Created', 'Projects Completed', 'Total Activity']);
            foreach ($report['trend'] as $bucket) {
                fputcsv($out, [
                    $bucket['start'],
                    $bucket['tasks_completed'],
                    $bucket['projects_created'],
                    $bucket['projects_completed'],
                    $bucket['total_activity'],
                ]);
            }
        });
    }

    public function exportCompanyCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        $report = $this->analytics->buildCompanyAnalytics($user);
        $filename = 'analytics-company-wide-' . now()->format('Y-m-d') . '.csv';

        return $this->streamCsv($filename, function ($out) use ($user, $report): void {
            fputcsv($out, ['Scrum Company-Wide Admin Analytics Report']);
            fputcsv($out, ['Manager', $user->name]);
            fputcsv($out, ['Generated At', $report['generated_at']->format('Y-m-d H:i')]);
            fputcsv($out, ['Overall Health Score', $report['kpis']['health_score'] . '% (' . $report['kpis']['health_label'] . ')']);
            fputcsv($out, []);

            fputcsv($out, ['TEAM HEALTH SUMMARY']);
            fputcsv($out, ['Team', 'Health Score', 'Status', 'Members', 'Active Members', 'Inactive Alerts', 'Active Projects', 'Completed Projects', 'Overdue Projects']);
            foreach ($report['team_summaries'] as $summary) {
                fputcsv($out, [
                    $summary['team']->name,
                    $summary['health_score'] . '%',
                    $summary['health_label'],
                    $summary['members_count'],
                    $summary['active_members'],
                    $summary['inactive_alerts'],
                    $summary['active_projects'],
                    $summary['completed_projects'],
                    $summary['overdue_projects'],
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['COMPANY-WIDE PROJECT HEALTH']);
            fputcsv($out, ['Project', 'Team', 'Status', 'Health', 'Members', 'Deadline']);
            foreach ($report['project_rows'] as $row) {
                fputcsv($out, [
                    $row['project']->name,
                    $row['team']->name,
                    $row['project']->statusLabel(),
                    $row['health'],
                    $row['members_count'],
                    $row['project']->deadline?->format('Y-m-d') ?? 'No deadline',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['INACTIVE-MEMBER ALERTS']);
            fputcsv($out, ['Name', 'Email', 'Team', 'Role', 'Status', 'Reason']);
            foreach ($report['inactive_alerts'] as $alert) {
                fputcsv($out, [
                    $alert['user']->name,
                    $alert['user']->email,
                    $alert['team']->name,
                    $alert['role'],
                    ucfirst(str_replace('_', ' ', $alert['health_status'])),
                    $alert['health_reason'],
                ]);
            }
        });
    }

    public function printView(Request $request, Team $team): View
    {
        $user = $request->user();

        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);
            $report = $this->analytics->buildTeamAnalytics($team, $user);
        } else {
            abort_unless($team->hasMember($user), 403);
            $report = $this->analytics->buildMemberAnalytics($team, $user);
        }

        return view('analytics.print', [
            'user' => $user,
            'report' => $report,
            'backUrl' => route('teams.analytics.index', $team),
        ]);
    }

    public function printCompanyView(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        $report = $this->analytics->buildCompanyAnalytics($user);

        return view('analytics.print', [
            'user' => $user,
            'report' => $report,
            'backUrl' => route('analytics.company'),
        ]);
    }

    private function streamCsv(string $filename, callable $writer): StreamedResponse
    {
        return response()->streamDownload(function () use ($writer): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Google Sheets and Excel open special characters cleanly
            fwrite($out, "\xEF\xBB\xBF");
            $writer($out);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function resolveBackTeam($user): ?Team
    {
        $teams = $user->createdTeams()->latest()->get();
        if (session()->has('active_team_id')) {
            $active = $teams->firstWhere('id', (int) session('active_team_id'));
            if ($active) {
                return $active;
            }
        }

        return $teams->first();
    }
}
