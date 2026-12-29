<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MessageController extends Controller
{
    private const BLOCKED_EXTENSIONS = [
        'exe', 'bat', 'cmd', 'com', 'msi', 'ps1', 'vbs', 'sh', 'dll', 'php', 'phtml', 'phar', 'scr', 'hta',
    ];

    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $memberships = $team->memberships()
            ->with('user')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$team->created_by])
            ->orderBy('joined_at')
            ->get();

        $dmMemberships = $memberships
            ->filter(fn ($m) => (int) $m->user_id !== (int) $user->id)
            ->values();

        $activeDmUser = null;
        $requestedDmId = $request->query('dm');

        if ($requestedDmId !== null && $requestedDmId !== '') {
            $dmMembership = $dmMemberships->firstWhere('user_id', (int) $requestedDmId);
            abort_unless($dmMembership !== null, 404);
            $activeDmUser = $dmMembership->user;
        }

        $latestTeamMessage = Message::where('team_id', $team->id)
            ->whereNull('recipient_id')
            ->with(['sender:id,name', 'poll'])
            ->latest('id')
            ->first();

        $dmThreads = $dmMemberships->map(function ($membership) use ($team, $user) {
            $other = $membership->user;
            $latest = $this->threadQuery($team, $user, $other)
                ->with(['sender:id,name', 'poll'])
                ->latest('id')
                ->first();

            return [
                'user' => $other,
                'role' => $membership->role,
                'latest' => $latest,
            ];
        });

        $messages = $this->threadQuery($team, $user, $activeDmUser)
            ->with(['team', 'sender:id,name,email,avatar_path', 'poll.options', 'poll.votes'])
            ->orderBy('id')
            ->get()
            ->take(-100)
            ->values();

        $initialPayloads = $messages
            ->map(fn (Message $message) => $message->toPayload($user))
            ->values()
            ->all();

        return view('messages.index', [
            'user' => $user,
            'team' => $team,
            'activeDmUser' => $activeDmUser,
            'activeDmRole' => $activeDmUser
                ? ($dmMemberships->firstWhere('user_id', $activeDmUser->id)?->role ?? 'Member')
                : null,
            'latestTeamMessage' => $latestTeamMessage,
            'dmThreads' => $dmThreads,
            'initialMessages' => $initialPayloads,
            'lastMessageId' => $messages->last()?->id ?? 0,
        ]);
    }

    public function feed(Request $request, Team $team): JsonResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $activeDmUser = $this->resolveDmRecipient($team, $user, $request->query('dm'));
        $afterId = (int) $request->query('after_id', 0);

        $newMessages = $this->threadQuery($team, $user, $activeDmUser)
            ->where('id', '>', $afterId)
            ->with(['team', 'sender:id,name,email,avatar_path', 'poll.options', 'poll.votes'])
            ->orderBy('id')
            ->get()
            ->map(fn (Message $message) => $message->toPayload($user))
            ->values();

        $polls = $this->threadQuery($team, $user, $activeDmUser)
            ->where('type', Message::TYPE_POLL)
            ->with(['poll.options', 'poll.votes'])
            ->get()
            ->filter(fn (Message $message) => $message->poll !== null)
            ->map(fn (Message $message) => $message->poll->toPayload($team->id, (int) $user->id))
            ->values();

        $existingIds = $this->threadQuery($team, $user, $activeDmUser)
            ->pluck('id')
            ->values();

        return response()->json([
            'messages' => $newMessages,
            'polls' => $polls,
            'existing_ids' => $existingIds,
        ]);
    }

    public function store(Request $request, Team $team): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $validated = $request->validate([
            'recipient_id' => ['nullable', 'integer'],
            'body' => ['nullable', 'string', 'max:4000'],
            'attachment' => [
                'nullable',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $extension = strtolower((string) $value->getClientOriginalExtension());
                    if ($extension !== '' && in_array($extension, self::BLOCKED_EXTENSIONS, true)) {
                        $fail("Executable or script files (.{$extension}) are not allowed for security reasons.");
                    }
                },
            ],
        ]);

        $recipient = $this->resolveDmRecipient($team, $user, $validated['recipient_id'] ?? null);
        $body = isset($validated['body']) ? trim($validated['body']) : '';
        $hasFile = $request->hasFile('attachment');

        if ($body === '' && ! $hasFile) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please enter a message or attach a file.'], 422);
            }

            return back()->withErrors(['body' => 'Please enter a message or attach a file.']);
        }

        $attachmentData = [
            'attachment_path' => null,
            'attachment_name' => null,
            'attachment_mime' => null,
            'attachment_size' => null,
        ];

        if ($hasFile) {
            $file = $request->file('attachment');
            $path = $file->store("messages/team-{$team->id}", 'local');
            $attachmentData = [
                'attachment_path' => $path,
                'attachment_name' => $file->getClientOriginalName(),
                'attachment_mime' => $file->getMimeType(),
                'attachment_size' => $file->getSize(),
            ];
        }

        $message = Message::create(array_merge([
            'team_id' => $team->id,
            'sender_id' => $user->id,
            'recipient_id' => $recipient?->id,
            'type' => $hasFile ? Message::TYPE_MEDIA : Message::TYPE_TEXT,
            'body' => $body !== '' ? $body : null,
        ], $attachmentData));

        $message->load(['team', 'sender:id,name,email,avatar_path', 'poll.options', 'poll.votes']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message->toPayload($user),
            ], 201);
        }

        return redirect()->route('teams.messages.index', array_filter([
            'team' => $team,
            'dm' => $recipient?->id,
        ]));
    }

    public function storePoll(Request $request, Team $team): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $rawOptions = array_values(array_filter(
            array_map(fn ($value) => is_string($value) ? trim($value) : '', (array) $request->input('options', [])),
            fn (string $value) => $value !== ''
        ));

        $request->merge(['options' => $rawOptions]);

        $validated = $request->validate([
            'recipient_id' => ['nullable', 'integer'],
            'question' => ['required', 'string', 'max:255'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*' => ['required', 'string', 'max:160'],
        ], [
            'options.min' => 'A poll needs at least 2 options.',
        ]);

        $recipient = $this->resolveDmRecipient($team, $user, $validated['recipient_id'] ?? null);

        $message = DB::transaction(function () use ($team, $user, $recipient, $validated): Message {
            $message = Message::create([
                'team_id' => $team->id,
                'sender_id' => $user->id,
                'recipient_id' => $recipient?->id,
                'type' => Message::TYPE_POLL,
                'body' => trim($validated['question']),
            ]);

            $poll = Poll::create([
                'message_id' => $message->id,
                'question' => trim($validated['question']),
            ]);

            foreach (array_values($validated['options']) as $index => $label) {
                PollOption::create([
                    'poll_id' => $poll->id,
                    'label' => $label,
                    'position' => $index,
                ]);
            }

            return $message;
        });

        $message->load(['team', 'sender:id,name,email,avatar_path', 'poll.options', 'poll.votes']);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message->toPayload($user),
            ], 201);
        }

        return redirect()->route('teams.messages.index', array_filter([
            'team' => $team,
            'dm' => $recipient?->id,
        ]));
    }

    public function vote(Request $request, Team $team, Poll $poll): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $message = $poll->message;
        abort_unless($message && (int) $message->team_id === (int) $team->id, 404);
        $this->authorizeMessageAccess($user, $team, $message);

        $validated = $request->validate([
            'option_id' => [
                'required',
                'integer',
                Rule::exists('poll_options', 'id')->where(fn ($q) => $q->where('poll_id', $poll->id)),
            ],
        ]);

        PollVote::updateOrCreate(
            ['poll_id' => $poll->id, 'user_id' => $user->id],
            ['poll_option_id' => (int) $validated['option_id']]
        );

        $poll->load(['options', 'votes']);

        if ($request->expectsJson()) {
            return response()->json([
                'poll' => $poll->toPayload($team->id, (int) $user->id),
            ]);
        }

        return back();
    }

    public function attachment(Request $request, Team $team, Message $message): Response
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $message->team_id === (int) $team->id, 404);
        $this->authorizeMessageAccess($user, $team, $message);

        abort_unless($message->attachment_path && Storage::disk('local')->exists($message->attachment_path), 404);

        $safeInline = $message->isImageAttachment()
            || $message->isVideoAttachment()
            || $message->isAudioAttachment()
            || $message->attachment_mime === 'application/pdf';

        if ($request->boolean('download') || ! $safeInline) {
            return Storage::disk('local')->download(
                $message->attachment_path,
                $message->attachment_name ?: basename($message->attachment_path)
            );
        }

        return Storage::disk('local')->response(
            $message->attachment_path,
            $message->attachment_name ?: basename($message->attachment_path),
            ['Content-Type' => $message->attachment_mime ?: 'application/octet-stream']
        );
    }

    public function destroy(Request $request, Team $team, Message $message): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $message->team_id === (int) $team->id, 404);

        $isSender = (int) $message->sender_id === (int) $user->id;
        $isOwner = $team->isOwnedBy($user);
        abort_unless($isSender || $isOwner, 403);

        if ($message->isDm() && ! $isSender) {
            abort(403, 'Only the sender can delete a direct message.');
        }

        $attachmentPath = $message->attachment_path;
        $deletedId = $message->id;
        $message->delete();

        if ($attachmentPath) {
            Storage::disk('local')->delete($attachmentPath);
        }

        if ($request->expectsJson()) {
            return response()->json(['deleted_id' => $deletedId]);
        }

        return back()->with('status', 'Message deleted.');
    }

    private function threadQuery(Team $team, User $user, ?User $dmPartner): Builder
    {
        $query = Message::where('team_id', $team->id);

        if ($dmPartner === null) {
            return $query->whereNull('recipient_id');
        }

        return $query->where(function (Builder $q) use ($user, $dmPartner): void {
            $q->where(function (Builder $inner) use ($user, $dmPartner): void {
                $inner->where('sender_id', $user->id)
                    ->where('recipient_id', $dmPartner->id);
            })->orWhere(function (Builder $inner) use ($user, $dmPartner): void {
                $inner->where('sender_id', $dmPartner->id)
                    ->where('recipient_id', $user->id);
            });
        });
    }

    private function resolveDmRecipient(Team $team, User $user, mixed $recipientId): ?User
    {
        if ($recipientId === null || $recipientId === '') {
            return null;
        }

        $id = (int) $recipientId;
        abort_if($id === (int) $user->id, 422, 'You cannot start a direct message with yourself.');

        $membership = $team->memberships()
            ->with('user')
            ->where('user_id', $id)
            ->first();

        abort_unless($membership !== null, 404);

        return $membership->user;
    }

    private function authorizeTeamAccess(User $user, Team $team): void
    {
        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);

            return;
        }

        abort_unless($team->hasMember($user), 403);
    }

    private function authorizeMessageAccess(User $user, Team $team, Message $message): void
    {
        if ($message->isTeamMessage()) {
            return;
        }

        abort_unless(
            (int) $message->sender_id === (int) $user->id
                || (int) $message->recipient_id === (int) $user->id,
            403
        );
    }
}
