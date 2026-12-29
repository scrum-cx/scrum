<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Message;
use App\Models\PeerFeedback;
use App\Models\Task;
use App\Services\AiSummaryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(private readonly AiSummaryService $aiSummary) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $teams = ($user->isManager()
            ? $user->createdTeams()->with('creator')->orderBy('name')->get(['id', 'name', 'created_by'])
            : $user->joinedTeams()->with('creator')->orderBy('teams.name')->get(['teams.id', 'teams.name', 'teams.created_by']))
            ->reject(fn ($team) => $team->isLocked())
            ->values();

        $teamIds = $teams->pluck('id')->all();
        $selectedTeam = $teams->first();

        $individualUpdate = $this->aiSummary->getOrCreateLocalIndividualUpdate($user);
        $teamUpdate = $selectedTeam
            ? $this->aiSummary->getOrCreateLocalTeamUpdate($selectedTeam, $user)
            : null;

        // Merge highlights, suggested next steps, and deadline alerts into one deduplicated list
        $mergedSummaryItems = collect([
            ...($individualUpdate->highlights ?? []),
            ...($individualUpdate->suggested_next_steps ?? []),
            ...($individualUpdate->risks ?? []),
            ...($teamUpdate?->highlights ?? []),
            ...($teamUpdate?->suggested_next_steps ?? []),
            ...($teamUpdate?->risks ?? []),
        ])
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn (string $item) => $item !== '')
            ->unique(fn (string $item) => mb_strtolower($item))
            ->values();

        // Checklist alerts: unread notifications (members only), recent incoming messages, and new manager feedback
        $unreadNotifications = $user->isManager()
            ? collect()
            : AppNotification::where('user_id', $user->id)
                ->whereNull('read_at')
                ->latest()
                ->limit(10)
                ->get();

        $recentMessages = $teamIds === []
            ? collect()
            : Message::with(['team:id,name', 'sender:id,name', 'poll'])
                ->whereIn('team_id', $teamIds)
                ->where('sender_id', '!=', $user->id)
                ->where('created_at', '>=', now()->subDays(7))
                ->where(function ($query) use ($user): void {
                    $query->whereNull('recipient_id')
                        ->orWhere('recipient_id', $user->id);
                })
                ->latest('id')
                ->get()
                ->unique(fn (Message $msg) => $msg->team_id . '-' . ($msg->recipient_id === null ? 'team' : 'dm-' . $msg->sender_id))
                ->take(8)
                ->values();

        $managerFeedback = $teamIds === []
            ? collect()
            : PeerFeedback::with(['team:id,name', 'sender:id,name'])
                ->whereIn('team_id', $teamIds)
                ->where('to_user_id', $user->id)
                ->where('is_manager_feedback', true)
                ->where('created_at', '>=', now()->subDays(14))
                ->latest()
                ->limit(8)
                ->get();

        $checklistAlerts = collect()
            ->concat($unreadNotifications->map(fn (AppNotification $n) => [
                'kind' => $n->typeLabel(),
                'badge_classes' => $n->badgeClasses(),
                'title' => $n->title,
                'meta' => $n->message,
                'time' => $n->created_at,
                'url' => $n->link_url ?: route('notifications.index'),
            ]))
            ->concat($recentMessages->map(fn (Message $m) => [
                'kind' => $m->isDm() ? 'DM' : 'Message',
                'badge_classes' => 'bg-teal-100 text-teal-700',
                'title' => ($m->sender?->name ?? 'Teammate') . ' · ' . ($m->team?->name ?? 'Team'),
                'meta' => $m->previewText(),
                'time' => $m->created_at,
                'url' => $m->isDm()
                    ? route('teams.messages.index', ['team' => $m->team_id, 'dm' => $m->sender_id])
                    : route('teams.messages.index', $m->team_id),
            ]))
            ->concat($managerFeedback->map(fn (PeerFeedback $f) => [
                'kind' => 'Manager Feedback',
                'badge_classes' => 'bg-indigo-100 text-indigo-700',
                'title' => ($f->sender?->name ?? 'Manager') . ' · ' . ($f->team?->name ?? 'Team') . ' (' . $f->starsText() . ')',
                'meta' => $f->message,
                'time' => $f->created_at,
                'url' => route('teams.feedback.index', $f->team_id),
            ]))
            ->sortByDesc('time')
            ->values();

        // Pending tasks (To Do / Doing) across all unlocked teams the user owns or joined projects in
        if ($teamIds === []) {
            $pendingTasks = collect();
        } elseif ($user->isManager()) {
            $pendingTasks = Task::with(['team:id,name', 'project:id,name', 'assignee:id,name'])
                ->whereIn('team_id', $teamIds)
                ->where('status', '!=', Task::STATUS_DONE)
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Task::STATUS_TODO])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->latest()
                ->get();
        } else {
            $projectIds = $user->projects()
                ->whereIn('projects.team_id', $teamIds)
                ->pluck('projects.id')
                ->all();

            $pendingTasks = Task::with(['team:id,name', 'project:id,name', 'assignee:id,name'])
                ->whereIn('team_id', $teamIds)
                ->where('status', '!=', Task::STATUS_DONE)
                ->where(function ($query) use ($user, $projectIds): void {
                    $query->where('assigned_to', $user->id);
                    if ($projectIds !== []) {
                        $query->orWhereIn('project_id', $projectIds);
                    }
                })
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Task::STATUS_TODO])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->latest()
                ->get();
        }

        return view('home.index', [
            'user' => $user,
            'selectedTeam' => $selectedTeam,
            'individualUpdate' => $individualUpdate,
            'mergedSummaryItems' => $mergedSummaryItems,
            'checklistAlerts' => $checklistAlerts,
            'pendingTasks' => $pendingTasks,
        ]);
    }
}
