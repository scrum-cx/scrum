<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MeetingController extends Controller
{
    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $meetings = $team->meetings()
            ->with(['creator:id,name', 'notesUpdatedBy:id,name'])
            ->get();

        $ongoingMeetings = $meetings->where('status', Meeting::STATUS_ONGOING)->sortByDesc('started_at')->values();
        $scheduledMeetings = $meetings->where('status', Meeting::STATUS_SCHEDULED)->sortBy('scheduled_at')->values();
        $endedMeetings = $meetings->where('status', Meeting::STATUS_ENDED)->sortByDesc('ended_at')->values();

        return view('meetings.index', [
            'user' => $user,
            'team' => $team,
            'ongoingMeetings' => $ongoingMeetings,
            'scheduledMeetings' => $scheduledMeetings,
            'endedMeetings' => $endedMeetings,
        ]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $startNow = $request->boolean('start_now');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'scheduled_at' => [$startNow ? 'nullable' : 'required', 'date'],
        ]);

        $meeting = Meeting::create([
            'team_id' => $team->id,
            'created_by' => $user->id,
            'title' => trim($validated['title']),
            'scheduled_at' => $startNow ? now() : $validated['scheduled_at'],
            'status' => $startNow ? Meeting::STATUS_ONGOING : Meeting::STATUS_SCHEDULED,
            'started_at' => $startNow ? now() : null,
        ]);

        if ($startNow) {
            return redirect()
                ->route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting])
                ->with('status', "Audio call \"{$meeting->title}\" is now live.");
        }

        return redirect()
            ->route('teams.meetings.index', $team)
            ->with('status', "Meeting \"{$meeting->title}\" scheduled.");
    }

    public function show(Request $request, Team $team, Meeting $meeting): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        $meeting->load(['creator:id,name', 'notesUpdatedBy:id,name']);

        return view('meetings.show', [
            'user' => $user,
            'team' => $team,
            'meeting' => $meeting,
            'jitsiDomain' => $meeting->jitsiDomain(),
        ]);
    }

    public function start(Request $request, Team $team, Meeting $meeting): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        $meeting->start();

        return redirect()
            ->route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting])
            ->with('status', "Audio call \"{$meeting->title}\" started.");
    }

    public function end(Request $request, Team $team, Meeting $meeting): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        if ($request->has('notes')) {
            $validated = $request->validate([
                'notes' => ['nullable', 'string', 'max:20000'],
            ]);
            $meeting->notes = $validated['notes'];
            $meeting->notes_updated_at = now();
            $meeting->notes_updated_by = $user->id;
        }

        $meeting->end();

        return redirect()
            ->route('teams.meetings.index', $team)
            ->with('status', "Call \"{$meeting->title}\" ended and meeting notes saved.");
    }

    public function saveNotes(Request $request, Team $team, Meeting $meeting): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:20000'],
        ]);

        $meeting->update([
            'notes' => $validated['notes'],
            'notes_updated_at' => now(),
            'notes_updated_by' => $user->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'updated_at' => $meeting->notes_updated_at?->format('M j, g:i A'),
                'updated_by' => $user->name,
            ]);
        }

        return back()->with('status', 'Meeting notes saved.');
    }

    public function destroy(Request $request, Team $team, Meeting $meeting): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        $canDelete = (int) $meeting->created_by === (int) $user->id || $team->isOwnedBy($user);
        abort_unless($canDelete, 403);

        $title = $meeting->title;
        $meeting->delete();

        return redirect()
            ->route('teams.meetings.index', $team)
            ->with('status', "Meeting \"{$title}\" deleted.");
    }

    private function authorizeTeamAccess(User $user, Team $team): void
    {
        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);

            return;
        }

        abort_unless($team->hasMember($user), 403);
    }

    private function ensureMeetingBelongsToTeam(Team $team, Meeting $meeting): void
    {
        abort_unless((int) $meeting->team_id === (int) $team->id, 404);
    }
}
