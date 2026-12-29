@extends('layouts.app')

@section('title', $meeting->title . ' — Audio Call')

@section('content')
    <div
        id="meeting-room-app"
        data-is-ongoing="{{ $meeting->isOngoing() ? '1' : '0' }}"
        data-display-name="{{ $user->name }}"
        data-user-initials="{{ $user->initials() }}"
        data-notes-url="{{ route('teams.meetings.notes', ['team' => $team, 'meeting' => $meeting]) }}"
        data-webrtc-join-url="{{ route('teams.meetings.webrtc.join', ['team' => $team, 'meeting' => $meeting]) }}"
        data-webrtc-signal-url="{{ route('teams.meetings.webrtc.signal', ['team' => $team, 'meeting' => $meeting]) }}"
        data-webrtc-poll-url="{{ route('teams.meetings.webrtc.poll', ['team' => $team, 'meeting' => $meeting]) }}"
        data-webrtc-leave-url="{{ route('teams.meetings.webrtc.leave', ['team' => $team, 'meeting' => $meeting]) }}"
        data-meetings-index-url="{{ route('teams.meetings.index', $team) }}"
        class="space-y-6"
    >
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('teams.meetings.index', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Meetings</span>
                </a>
                <a
                    href="{{ route('teams.show', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-600 shadow-xs transition hover:bg-slate-50"
                >
                    <span>Back to Team</span>
                </a>
            </div>

            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $meeting->statusBadgeClasses() }}">
                @if ($meeting->isOngoing())
                    <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                @endif
                <span>{{ $meeting->statusLabel() }}</span>
            </span>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        {{-- Main 2-Column Layout: Audio Call Room + Meeting Notes --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Left: In-App Audio Call --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-8">
                <div class="mb-4 border-b border-slate-100 pb-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-teal-700">{{ $team->name }}</p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $meeting->title }}</h1>
                    <p class="mt-1 text-xs text-slate-500">
                        Scheduled {{ $meeting->scheduled_at->format('D, M j, Y · g:i A') }}
                        &middot; Host: {{ $meeting->creator?->name }}
                    </p>
                </div>

                @if ($meeting->isOngoing())
                    {{-- Built-in WebRTC Audio Call Room --}}
                    <div
                        id="webrtc-audio-container"
                        class="flex min-h-[420px] flex-col justify-between overflow-hidden rounded-xl border border-slate-800 bg-slate-900 p-6"
                    >
                        <div class="flex items-center justify-between gap-2 text-xs text-slate-400">
                            <span class="inline-flex items-center gap-2 font-semibold text-emerald-400">
                                <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                <span>WebRTC Audio Room</span>
                            </span>
                            <span class="font-mono text-[11px] text-slate-500">{{ $meeting->room_name }}</span>
                        </div>

                        <div
                            id="webrtc-participants-grid"
                            class="my-6 grid flex-1 grid-cols-1 content-center gap-4 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <div class="flex flex-col items-center justify-center rounded-xl border border-slate-700/80 bg-slate-800/80 px-5 py-6 text-center">
                                <div class="flex h-16 w-16 items-center justify-center rounded-full bg-teal-600 text-lg font-bold text-white ring-2 ring-slate-700">
                                    {{ $user->initials() }}
                                </div>
                                <p class="mt-3 text-sm font-bold text-white">{{ $user->name }} (You)</p>
                                <span class="mt-1.5 inline-flex items-center rounded-full bg-slate-700 px-2.5 py-0.5 text-[11px] font-semibold text-slate-300">
                                    Connecting...
                                </span>
                            </div>
                        </div>

                        <div id="webrtc-remote-audio" class="hidden" aria-hidden="true"></div>
                    </div>

                    <p id="call-status-text" class="mt-3 text-xs text-slate-500 empty:hidden"></p>

                    {{-- Required Call Controls: Mic Mute + End Call --}}
                    <div class="mt-5 flex flex-wrap items-center justify-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <button
                            id="call-mute-btn"
                            type="button"
                            aria-pressed="false"
                            class="inline-flex items-center gap-2 rounded-lg bg-slate-800 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-700 cursor-pointer"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z" />
                            </svg>
                            <span id="call-mute-label">Mute Mic</span>
                        </button>

                        <form id="call-end-form" method="POST" action="{{ route('teams.meetings.end', ['team' => $team, 'meeting' => $meeting]) }}">
                            @csrf
                            <input id="call-end-notes-input" type="hidden" name="notes" value="">
                            <button
                                id="call-end-btn"
                                type="submit"
                                class="inline-flex items-center gap-2 rounded-lg bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-500 cursor-pointer"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 8l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2M5 3a2 2 0 00-2 2v1c0 8.284 6.716 15 15 15h1a2 2 0 002-2v-3.28a1 1 0 00-.684-.948l-4.493-1.498a1 1 0 00-1.21.502l-1.13 2.257a11.042 11.042 0 01-5.516-5.517l2.257-1.128a1 1 0 00.502-1.21L9.228 3.683A1 1 0 008.279 3H5z" />
                                </svg>
                                <span>End Call</span>
                            </button>
                        </form>
                    </div>
                @elseif ($meeting->isScheduled())
                    <div class="flex min-h-[260px] flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                        <p class="text-sm font-semibold text-slate-700">This meeting hasn&rsquo;t started yet</p>
                        <p class="mt-1 max-w-sm text-xs text-slate-500">
                            Start the audio call to notify the whole team on the Teams page that a call is ongoing.
                        </p>
                        <form method="POST" action="{{ route('teams.meetings.start', ['team' => $team, 'meeting' => $meeting]) }}" class="mt-5">
                            @csrf
                            <button
                                type="submit"
                                class="rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-500 cursor-pointer"
                            >
                                Start Audio Call
                            </button>
                        </form>
                    </div>
                @else
                    <div class="flex min-h-[220px] flex-col items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
                        <p class="text-sm font-semibold text-slate-700">This call has ended</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Ended {{ $meeting->ended_at?->format('M j, Y · g:i A') ?? 'earlier' }}.
                            You can still review or edit the meeting notes on the right.
                        </p>
                        <form method="POST" action="{{ route('teams.meetings.start', ['team' => $team, 'meeting' => $meeting]) }}" class="mt-5">
                            @csrf
                            <button
                                type="submit"
                                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 cursor-pointer"
                            >
                                Reopen Audio Call
                            </button>
                        </form>
                    </div>
                @endif
            </section>

            {{-- Right: Meeting Notes Text Box --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-4">
                <div class="mb-3 flex items-start justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Meeting Notes</h2>
                        <p class="text-xs text-slate-500">Shared notes saved for the whole team (Ctrl+S to save).</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('teams.meetings.notes', ['team' => $team, 'meeting' => $meeting]) }}" class="flex flex-1 flex-col gap-3">
                    @csrf
                    @method('PATCH')

                    <textarea
                        id="meeting-notes-textarea"
                        name="notes"
                        rows="14"
                        maxlength="20000"
                        placeholder="Type key decisions, action items, and discussion notes here..."
                        class="flex-1 resize-y rounded-xl border border-slate-300 p-3.5 text-sm leading-relaxed text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >{{ old('notes', $meeting->notes) }}</textarea>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p id="notes-save-status" class="text-xs text-slate-500">
                            @if ($meeting->notes_updated_at)
                                Saved {{ $meeting->notes_updated_at->format('M j, g:i A') }}{{ $meeting->notesUpdatedBy ? ' by ' . $meeting->notesUpdatedBy->name : '' }}
                            @else
                                Not saved yet
                            @endif
                        </p>

                        <button
                            id="save-notes-btn"
                            type="button"
                            class="rounded-lg bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-500 disabled:opacity-60 cursor-pointer"
                        >
                            Save Notes
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
@endsection
