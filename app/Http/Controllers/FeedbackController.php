<?php

namespace App\Http\Controllers;

use App\Models\PeerFeedback;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklyCheckIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeedbackController extends Controller
{
    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $isOwner = $user->isManager() && $team->isOwnedBy($user);
        $activeTab = $request->query('tab') === 'checkins' ? 'checkins' : 'feedback';

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        $rateableMembers = $memberships
            ->filter(fn ($m) => (int) $m->user_id !== (int) $user->id)
            ->values();

        $projects = $team->projects()
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Project::STATUS_COMPLETED])
            ->latest()
            ->get(['id', 'name', 'status']);

        $allTeamFeedback = PeerFeedback::where('team_id', $team->id)
            ->with(['sender:id,name', 'recipient:id,name', 'project:id,name,status'])
            ->latest()
            ->get();

        $memberRatingStats = $memberships->mapWithKeys(function ($membership) use ($allTeamFeedback) {
            $received = $allTeamFeedback->where('to_user_id', $membership->user_id);

            return [
                $membership->user_id => [
                    'count' => $received->count(),
                    'average' => $received->count() > 0 ? round((float) $received->avg('rating'), 1) : null,
                ],
            ];
        });

        $receivedFeedback = $allTeamFeedback->where('to_user_id', $user->id)->values();
        $givenFeedback = $allTeamFeedback->where('from_user_id', $user->id)->values();

        $currentWeekStart = Carbon::now()->startOfWeek()->toDateString();

        $myCurrentCheckIn = WeeklyCheckIn::where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->whereDate('week_start', $currentWeekStart)
            ->first();

        $checkInsQuery = WeeklyCheckIn::where('team_id', $team->id)
            ->with('user:id,name')
            ->orderByDesc('week_start')
            ->latest();

        if (! $isOwner) {
            $checkInsQuery->where('user_id', $user->id);
        }

        $checkIns = $checkInsQuery->get();

        return view('feedback.index', [
            'user' => $user,
            'team' => $team,
            'isOwner' => $isOwner,
            'activeTab' => $activeTab,
            'memberships' => $memberships,
            'rateableMembers' => $rateableMembers,
            'projects' => $projects,
            'memberRatingStats' => $memberRatingStats,
            'allTeamFeedback' => $isOwner ? $allTeamFeedback : collect(),
            'receivedFeedback' => $receivedFeedback,
            'givenFeedback' => $givenFeedback,
            'currentWeekStart' => $currentWeekStart,
            'myCurrentCheckIn' => $myCurrentCheckIn,
            'checkIns' => $checkIns,
            'preselectedMemberId' => $request->query('member'),
        ]);
    }

    public function storeFeedback(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $allowedMemberIds = $team->memberships()
            ->where('user_id', '!=', $user->id)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validated = $request->validate([
            'to_user_id' => ['required', 'integer', Rule::in($allowedMemberIds)],
            'project_id' => [
                'nullable',
                'integer',
                Rule::exists('projects', 'id')->where(fn ($q) => $q->where('team_id', $team->id)),
            ],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'to_user_id.in' => 'Please choose another member from this team.',
        ]);

        PeerFeedback::create([
            'team_id' => $team->id,
            'project_id' => $validated['project_id'] ?? null,
            'from_user_id' => $user->id,
            'to_user_id' => (int) $validated['to_user_id'],
            'rating' => (int) $validated['rating'],
            'message' => trim($validated['message']),
            'is_manager_feedback' => $user->isManager() && $team->isOwnedBy($user),
        ]);

        return redirect()
            ->route('teams.feedback.index', ['team' => $team, 'tab' => 'feedback'])
            ->with('status', 'Feedback and star rating submitted.');
    }

    public function destroyFeedback(Request $request, Team $team, PeerFeedback $feedback): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $feedback->team_id === (int) $team->id, 404);

        $canDelete = (int) $feedback->from_user_id === (int) $user->id || $team->isOwnedBy($user);
        abort_unless($canDelete, 403);

        $feedback->delete();

        return redirect()
            ->route('teams.feedback.index', ['team' => $team, 'tab' => 'feedback'])
            ->with('status', 'Feedback deleted.');
    }

    public function storeCheckIn(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $validated = $request->validate([
            'week_start' => ['nullable', 'date'],
            'completed_work' => ['required', 'string', 'max:3000'],
            'next_steps' => ['required', 'string', 'max:3000'],
            'blockers' => ['nullable', 'string', 'max:2000'],
            'mood_rating' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $weekStart = isset($validated['week_start'])
            ? Carbon::parse($validated['week_start'])->startOfWeek()->toDateString()
            : Carbon::now()->startOfWeek()->toDateString();

        $existing = WeeklyCheckIn::where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->whereDate('week_start', $weekStart)
            ->first();

        $attributes = [
            'completed_work' => trim($validated['completed_work']),
            'next_steps' => trim($validated['next_steps']),
            'blockers' => isset($validated['blockers']) && trim($validated['blockers']) !== ''
                ? trim($validated['blockers'])
                : null,
            'mood_rating' => (int) $validated['mood_rating'],
        ];

        if ($existing) {
            $existing->update($attributes);
        } else {
            WeeklyCheckIn::create(array_merge([
                'team_id' => $team->id,
                'user_id' => $user->id,
                'week_start' => $weekStart,
            ], $attributes));
        }

        return redirect()
            ->route('teams.feedback.index', ['team' => $team, 'tab' => 'checkins'])
            ->with('status', 'Weekly check-in saved for the week of ' . Carbon::parse($weekStart)->format('M j, Y') . '.');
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
