<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\MeetingSignal;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class MeetingController extends Controller
{
    private const STALE_PEER_SECONDS = 15;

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
        $meeting->participants()->delete();
        $meeting->signals()->delete();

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

    public function webrtcJoin(Request $request, Team $team, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        if (! $meeting->isOngoing()) {
            return response()->json([
                'status' => $meeting->status,
                'message' => 'This call is no longer ongoing.',
            ], 409);
        }

        $validated = $request->validate([
            'peer_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'is_muted' => ['nullable', 'boolean'],
        ]);

        $this->pruneStaleParticipants($meeting);

        MeetingParticipant::updateOrCreate(
            ['peer_id' => $validated['peer_id']],
            [
                'meeting_id' => $meeting->id,
                'user_id' => $user->id,
                'is_muted' => (bool) ($validated['is_muted'] ?? false),
                'last_seen_at' => now(),
            ]
        );

        $lastSignalId = (int) ($meeting->signals()->max('id') ?? 0);

        return response()->json([
            'status' => $meeting->status,
            'participants' => $this->activeParticipantsPayload($meeting),
            'last_signal_id' => $lastSignalId,
        ]);
    }

    public function webrtcSignal(Request $request, Team $team, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        if (! $meeting->isOngoing()) {
            return response()->json(['sent' => false, 'status' => $meeting->status], 409);
        }

        $validated = $request->validate([
            'from_peer_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'to_peer_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'type' => ['required', 'in:offer,answer,ice'],
            'payload' => ['required', 'array'],
        ]);

        $senderValid = MeetingParticipant::where('meeting_id', $meeting->id)
            ->where('peer_id', $validated['from_peer_id'])
            ->where('user_id', $user->id)
            ->exists();

        abort_unless($senderValid, 403);

        $recipientExists = MeetingParticipant::where('meeting_id', $meeting->id)
            ->where('peer_id', $validated['to_peer_id'])
            ->exists();

        if (! $recipientExists) {
            return response()->json(['sent' => false, 'reason' => 'recipient_left'], 200);
        }

        MeetingSignal::create([
            'meeting_id' => $meeting->id,
            'from_peer_id' => $validated['from_peer_id'],
            'to_peer_id' => $validated['to_peer_id'],
            'type' => $validated['type'],
            'payload' => json_encode($validated['payload']),
            'created_at' => now(),
        ]);

        return response()->json(['sent' => true]);
    }

    public function webrtcPoll(Request $request, Team $team, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        if (! $meeting->isOngoing()) {
            return response()->json([
                'status' => $meeting->status,
                'participants' => [],
                'signals' => [],
                'last_signal_id' => 0,
            ]);
        }

        $peerId = (string) $request->query('peer_id', '');
        $afterId = max(0, (int) $request->query('after_signal_id', 0));
        $isMuted = filter_var($request->query('is_muted', false), FILTER_VALIDATE_BOOLEAN);

        $this->pruneStaleParticipants($meeting);

        if ($peerId !== '') {
            MeetingParticipant::where('meeting_id', $meeting->id)
                ->where('peer_id', $peerId)
                ->where('user_id', $user->id)
                ->update([
                    'is_muted' => $isMuted,
                    'last_seen_at' => now(),
                ]);
        }

        $signals = $peerId === ''
            ? collect()
            : $meeting->signals()
                ->where('to_peer_id', $peerId)
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(100)
                ->get();

        $lastSignalId = $signals->isNotEmpty() ? (int) $signals->last()->id : $afterId;

        return response()->json([
            'status' => $meeting->status,
            'participants' => $this->activeParticipantsPayload($meeting),
            'signals' => $signals->map(fn (MeetingSignal $sig) => [
                'id' => $sig->id,
                'from_peer_id' => $sig->from_peer_id,
                'type' => $sig->type,
                'payload' => json_decode($sig->payload, true),
            ])->values(),
            'last_signal_id' => $lastSignalId,
        ]);
    }

    public function webrtcLeave(Request $request, Team $team, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        $this->ensureMeetingBelongsToTeam($team, $meeting);

        $peerId = (string) $request->input('peer_id', '');
        if ($peerId !== '') {
            $deleted = MeetingParticipant::where('meeting_id', $meeting->id)
                ->where('peer_id', $peerId)
                ->where('user_id', $user->id)
                ->delete();

            if ($deleted > 0) {
                $meeting->signals()
                    ->where(function ($q) use ($peerId): void {
                        $q->where('from_peer_id', $peerId)
                            ->orWhere('to_peer_id', $peerId);
                    })
                    ->delete();
            }
        }

        return response()->json(['left' => true]);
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

    private function pruneStaleParticipants(Meeting $meeting): void
    {
        $cutoff = Carbon::now()->subSeconds(self::STALE_PEER_SECONDS);
        $stalePeerIds = $meeting->participants()
            ->where('last_seen_at', '<', $cutoff)
            ->pluck('peer_id')
            ->all();

        if (! empty($stalePeerIds)) {
            $meeting->participants()->whereIn('peer_id', $stalePeerIds)->delete();
            $meeting->signals()
                ->where(function ($q) use ($stalePeerIds): void {
                    $q->whereIn('from_peer_id', $stalePeerIds)
                        ->orWhereIn('to_peer_id', $stalePeerIds);
                })
                ->delete();
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activeParticipantsPayload(Meeting $meeting): array
    {
        return $meeting->participants()
            ->with('user:id,name,account_type')
            ->orderBy('created_at')
            ->get()
            ->map(fn (MeetingParticipant $p) => [
                'peer_id' => $p->peer_id,
                'user_id' => $p->user_id,
                'name' => $p->user?->name ?? 'Teammate',
                'initials' => $p->user?->initials() ?? 'U',
                'is_muted' => (bool) $p->is_muted,
            ])
            ->values()
            ->all();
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
