<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamFile;
use App\Models\TeamFileVersion;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\GoogleIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GoogleIntegrationController extends Controller
{
    private const PENDING_ACTION_KEY = 'google_pending_action';

    private const OAUTH_STATE_KEY = 'google_oauth_state';

    public function __construct(
        private readonly GoogleIntegrationService $google,
        private readonly AnalyticsService $analytics
    ) {}

    public function exportTeamAnalyticsToSheets(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        if (! $this->google->isConfigured()) {
            return redirect()
                ->route('teams.analytics.index', $team)
                ->withErrors(['google' => 'Google OAuth is not configured yet. Add GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, and GOOGLE_REDIRECT_URI in .env.']);
        }

        $accessToken = $this->google->getValidAccessToken();
        if (! $accessToken) {
            return $this->redirectToGoogleOAuth([
                'type' => 'sheets_team',
                'team_id' => $team->id,
                'fallback_url' => route('teams.analytics.index', $team),
            ]);
        }

        return $this->performTeamSheetsExport($user, $team, $accessToken);
    }

    public function exportCompanyAnalyticsToSheets(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager(), 403);

        if (! $this->google->isConfigured()) {
            return redirect()
                ->route('analytics.company')
                ->withErrors(['google' => 'Google OAuth is not configured yet. Add GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, and GOOGLE_REDIRECT_URI in .env.']);
        }

        $accessToken = $this->google->getValidAccessToken();
        if (! $accessToken) {
            return $this->redirectToGoogleOAuth([
                'type' => 'sheets_company',
                'fallback_url' => route('analytics.company'),
            ]);
        }

        return $this->performCompanySheetsExport($user, $accessToken);
    }

    public function addFileToDrive(Request $request, Team $team, TeamFile $file, ?TeamFileVersion $version = null): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id, 404);

        $targetVersion = $version ?? $file->latestVersion;
        abort_unless($targetVersion && (int) $targetVersion->team_file_id === (int) $file->id, 404);

        $fallbackUrl = route('teams.folder.files.show', ['team' => $team, 'file' => $file]);

        if (! $this->google->isConfigured()) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Google OAuth is not configured yet. Add GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, and GOOGLE_REDIRECT_URI in .env.']);
        }

        $accessToken = $this->google->getValidAccessToken();
        if (! $accessToken) {
            return $this->redirectToGoogleOAuth([
                'type' => 'drive_file',
                'team_id' => $team->id,
                'file_id' => $file->id,
                'version_id' => $targetVersion->id,
                'fallback_url' => $fallbackUrl,
            ]);
        }

        return $this->performDriveUpload($file, $targetVersion, $accessToken, $fallbackUrl);
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = session()->pull(self::PENDING_ACTION_KEY);
        $expectedState = session()->pull(self::OAUTH_STATE_KEY);
        $fallbackUrl = is_array($pending) && ! empty($pending['fallback_url'])
            ? (string) $pending['fallback_url']
            : route('home');

        if ($request->filled('error')) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Google sign-in was cancelled or denied.']);
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === null || ! hash_equals($expectedState, $state) || $code === '') {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Invalid Google OAuth state. Please try again.']);
        }

        $tokens = $this->google->exchangeCodeForTokens($code);
        if (! $tokens) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Could not connect to your Google account. Check your credentials and redirect URI in .env.']);
        }

        if (! is_array($pending) || empty($pending['type'])) {
            return redirect($fallbackUrl)->with('status', 'Google account connected successfully.');
        }

        $user = $request->user();
        $accessToken = (string) $tokens['access_token'];

        return match ($pending['type']) {
            'sheets_team' => $this->performTeamSheetsExport(
                $user,
                Team::findOrFail((int) $pending['team_id']),
                $accessToken
            ),
            'sheets_company' => $this->performCompanySheetsExport($user, $accessToken),
            'drive_file' => $this->resumeDriveUpload($user, $pending, $accessToken, $fallbackUrl),
            default => redirect($fallbackUrl)->with('status', 'Google account connected.'),
        };
    }

    public function disconnect(): RedirectResponse
    {
        $this->google->clearTokens();

        return back()->with('status', 'Disconnected your Google account from this session.');
    }

    private function performTeamSheetsExport(User $user, Team $team, string $accessToken): RedirectResponse
    {
        $this->authorizeTeamAccess($user, $team);
        $fallbackUrl = route('teams.analytics.index', $team);

        if ($user->isManager()) {
            $report = $this->analytics->buildTeamAnalytics($team, $user);
            $title = "Scrum Analytics — {$team->name} (" . now()->format('Y-m-d') . ')';

            $sheets = [
                'Summary' => [
                    ['Scrum Team Health & Admin Analytics'],
                    ['Team', $team->name],
                    ['Generated At', $report['generated_at']->format('Y-m-d H:i')],
                    ['Health Score', $report['kpis']['health_score'] . '% (' . $report['kpis']['health_label'] . ')'],
                    ['Active Members', $report['kpis']['active_members'] . ' / ' . $report['kpis']['total_members']],
                    ['Inactive Alerts', $report['kpis']['inactive_alerts']],
                    ['Tasks Done / Left', $report['kpis']['tasks_done'] . ' / ' . $report['kpis']['tasks_remaining']],
                    ['Overdue Tasks', $report['kpis']['tasks_overdue']],
                ],
                'Members' => array_merge(
                    [['Name', 'Email', 'Role', 'Status', 'Workload', 'Tasks Done', 'Tasks Left', 'Assigned Projects', 'Active Projects', 'Overdue Projects', 'Notes']],
                    $report['member_rows']->map(fn (array $r) => [
                        $r['user']->name,
                        $r['user']->email,
                        $r['role'],
                        ucfirst(str_replace('_', ' ', $r['health_status'])),
                        $r['workload_level'],
                        $r['tasks_completed'],
                        $r['tasks_remaining'],
                        $r['assigned_projects'],
                        $r['active_projects'],
                        $r['overdue_projects'],
                        $r['health_reason'],
                    ])->all()
                ),
                'Projects' => array_merge(
                    [['Project', 'Status', 'Health', 'Members', 'Deadline']],
                    $report['project_rows']->map(fn (array $r) => [
                        $r['project']->name,
                        $r['project']->statusLabel(),
                        $r['health'],
                        $r['members_count'],
                        $r['project']->deadline?->format('Y-m-d') ?? 'No deadline',
                    ])->all()
                ),
                'Weekly Trend' => array_merge(
                    [['Week Starting', 'Tasks Completed', 'Projects Created', 'Projects Completed', 'Members Joined', 'Total Activity']],
                    array_map(fn (array $b) => [
                        $b['start'],
                        $b['tasks_completed'] ?? 0,
                        $b['projects_created'],
                        $b['projects_completed'],
                        $b['members_joined'],
                        $b['total_activity'],
                    ], $report['trend'])
                ),
            ];
        } else {
            $report = $this->analytics->buildMemberAnalytics($team, $user);
            $title = "Scrum Personal Analytics — {$user->name} ({$team->name})";

            $sheets = [
                'Summary' => [
                    ['Scrum Employee Personal Dashboard'],
                    ['Member', $user->name],
                    ['Team', $team->name],
                    ['Role', $report['role']],
                    ['Generated At', $report['generated_at']->format('Y-m-d H:i')],
                    ['Workload Level', $report['kpis']['workload_level']],
                    ['Tasks This Week', $report['kpis']['tasks_this_week']],
                    ['Tasks Done / Left', $report['kpis']['tasks_done'] . ' / ' . $report['kpis']['tasks_remaining']],
                    ['Overdue Tasks', $report['kpis']['tasks_overdue']],
                ],
                'My Tasks' => array_merge(
                    [['Task', 'Team', 'Project', 'Status', 'Priority', 'Due Date']],
                    $report['all_my_tasks']->map(fn ($t) => [
                        $t->title,
                        $t->team?->name ?? '',
                        $t->project?->name ?? '',
                        $t->statusLabel(),
                        $t->priorityLabel(),
                        $t->due_date?->format('Y-m-d') ?? 'No deadline',
                    ])->all()
                ),
                'Weekly Trend' => array_merge(
                    [['Week Starting', 'Tasks Completed', 'Projects Created', 'Projects Completed', 'Total Activity']],
                    array_map(fn (array $b) => [
                        $b['start'],
                        $b['tasks_completed'] ?? 0,
                        $b['projects_created'],
                        $b['projects_completed'],
                        $b['total_activity'],
                    ], $report['trend'])
                ),
            ];
        }

        $sheetUrl = $this->google->createSpreadsheet($accessToken, $title, $sheets);
        if (! $sheetUrl) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Could not create the Google Sheet. Verify Google Sheets API is enabled and try again.']);
        }

        return redirect()->away($sheetUrl);
    }

    private function performCompanySheetsExport(User $user, string $accessToken): RedirectResponse
    {
        abort_unless($user->isManager(), 403);
        $fallbackUrl = route('analytics.company');

        $report = $this->analytics->buildCompanyAnalytics($user);
        $title = 'Scrum Company-Wide Analytics (' . now()->format('Y-m-d') . ')';

        $sheets = [
            'Summary' => [
                ['Scrum Company-Wide Admin Analytics'],
                ['Manager', $user->name],
                ['Generated At', $report['generated_at']->format('Y-m-d H:i')],
                ['Health Score', $report['kpis']['health_score'] . '% (' . $report['kpis']['health_label'] . ')'],
                ['Teams Managed', $report['kpis']['total_teams']],
                ['Unique Members', $report['kpis']['unique_members']],
                ['Inactive Alerts', $report['kpis']['inactive_alerts']],
                ['Tasks Done / Left', $report['kpis']['tasks_done'] . ' / ' . $report['kpis']['tasks_remaining']],
            ],
            'Teams' => array_merge(
                [['Team', 'Health Score', 'Status', 'Active Members', 'Total Members', 'Inactive Alerts', 'Active Projects', 'Completed Projects', 'Overdue Projects']],
                $report['team_summaries']->map(fn (array $s) => [
                    $s['team']->name,
                    $s['health_score'] . '%',
                    $s['health_label'],
                    $s['active_members'],
                    $s['members_count'],
                    $s['inactive_alerts'],
                    $s['active_projects'],
                    $s['completed_projects'],
                    $s['overdue_projects'],
                ])->all()
            ),
            'Projects' => array_merge(
                [['Project', 'Team', 'Status', 'Health', 'Members', 'Deadline']],
                $report['project_rows']->map(fn (array $r) => [
                    $r['project']->name,
                    $r['team']->name,
                    $r['project']->statusLabel(),
                    $r['health'],
                    $r['members_count'],
                    $r['project']->deadline?->format('Y-m-d') ?? 'No deadline',
                ])->all()
            ),
            'Inactive Alerts' => array_merge(
                [['Name', 'Email', 'Team', 'Role', 'Status', 'Reason']],
                $report['inactive_alerts']->map(fn (array $a) => [
                    $a['user']->name,
                    $a['user']->email,
                    $a['team']->name,
                    $a['role'],
                    ucfirst(str_replace('_', ' ', $a['health_status'])),
                    $a['health_reason'],
                ])->all()
            ),
        ];

        $sheetUrl = $this->google->createSpreadsheet($accessToken, $title, $sheets);
        if (! $sheetUrl) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Could not create the Google Sheet. Verify Google Sheets API is enabled and try again.']);
        }

        return redirect()->away($sheetUrl);
    }

    /**
     * @param  array<string, mixed>  $pending
     */
    private function resumeDriveUpload(User $user, array $pending, string $accessToken, string $fallbackUrl): RedirectResponse
    {
        $team = Team::findOrFail((int) $pending['team_id']);
        $this->authorizeTeamAccess($user, $team);

        $file = TeamFile::where('id', (int) $pending['file_id'])
            ->where('team_id', $team->id)
            ->firstOrFail();

        $version = TeamFileVersion::where('id', (int) $pending['version_id'])
            ->where('team_file_id', $file->id)
            ->firstOrFail();

        return $this->performDriveUpload($file, $version, $accessToken, $fallbackUrl);
    }

    private function performDriveUpload(
        TeamFile $file,
        TeamFileVersion $version,
        string $accessToken,
        string $fallbackUrl
    ): RedirectResponse {
        $uploadName = $version->original_name ?: $file->name;

        $result = $this->google->uploadLocalFileToDrive(
            $accessToken,
            $version->storage_path,
            $uploadName,
            $version->mime_type
        );

        if (! $result) {
            return redirect($fallbackUrl)
                ->withErrors(['google' => 'Could not upload the file to Google Drive. Verify Google Drive API is enabled and try again.']);
        }

        return redirect()->away($result['webViewLink']);
    }

    /**
     * @param  array<string, mixed>  $pendingAction
     */
    private function redirectToGoogleOAuth(array $pendingAction): RedirectResponse
    {
        $state = Str::random(40);
        session([
            self::OAUTH_STATE_KEY => $state,
            self::PENDING_ACTION_KEY => $pendingAction,
        ]);

        return redirect()->away($this->google->buildAuthUrl($state));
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
