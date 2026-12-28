<?php

namespace App\Http\Controllers;

use App\Models\SupportRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportRequestController extends Controller
{
    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $isOwner = $user->isManager() && $team->isOwnedBy($user);
        $filter = $request->query('status', 'all');

        $baseQuery = SupportRequest::where('team_id', $team->id);
        if (! $isOwner) {
            $baseQuery->where('user_id', $user->id);
        }

        $openCount = (clone $baseQuery)->where('status', SupportRequest::STATUS_OPEN)->count();
        $solvedCount = (clone $baseQuery)->where('status', SupportRequest::STATUS_SOLVED)->count();

        $listQuery = (clone $baseQuery)
            ->with(['user:id,name,email', 'resolver:id,name'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SupportRequest::STATUS_OPEN])
            ->latest();

        if ($filter === 'open') {
            $listQuery->where('status', SupportRequest::STATUS_OPEN);
        } elseif ($filter === 'solved') {
            $listQuery->where('status', SupportRequest::STATUS_SOLVED);
        }

        return view('support.index', [
            'user' => $user,
            'team' => $team,
            'isOwner' => $isOwner,
            'filter' => $filter,
            'requests' => $listQuery->get(),
            'openCount' => $openCount,
            'solvedCount' => $solvedCount,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_if($user->isManager(), 403, 'Support requests are submitted by team members.');

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(SupportRequest::CATEGORIES))],
            'description' => ['required', 'string', 'max:3000'],
        ]);

        $supportRequest = SupportRequest::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'subject' => trim($validated['subject']),
            'category' => $validated['category'],
            'description' => trim($validated['description']),
            'status' => SupportRequest::STATUS_OPEN,
        ]);

        return redirect()
            ->route('teams.support.index', $team)
            ->with('status', "Support request \"{$supportRequest->subject}\" sent to your manager.");
    }

    public function solve(Request $request, Team $team, SupportRequest $supportRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
        abort_unless((int) $supportRequest->team_id === (int) $team->id, 404);

        $validated = $request->validate([
            'manager_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $supportRequest->markSolved($user, $validated['manager_note'] ?? null);

        return back()->with('status', "Marked \"{$supportRequest->subject}\" as solved.");
    }

    public function reopen(Request $request, Team $team, SupportRequest $supportRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isManager() && $team->isOwnedBy($user), 403);
        abort_unless((int) $supportRequest->team_id === (int) $team->id, 404);

        $supportRequest->reopen();

        return back()->with('status', "Reopened \"{$supportRequest->subject}\".");
    }

    public function destroy(Request $request, Team $team, SupportRequest $supportRequest): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $supportRequest->team_id === (int) $team->id, 404);

        $canDelete = (int) $supportRequest->user_id === (int) $user->id || $team->isOwnedBy($user);
        abort_unless($canDelete, 403);

        $supportRequest->delete();

        return back()->with('status', 'Support request deleted.');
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
