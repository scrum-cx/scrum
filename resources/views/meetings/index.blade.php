@extends('layouts.app')

@section('title', 'Meetings — ' . $team->name)

@section('content')
    <div class="space-y-6">
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-700">
                {{ $team->name }} &middot; Audio Calls
            </span>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3 text-sm text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Live Ongoing Call Banner --}}
        @if ($ongoingMeetings->isNotEmpty())
            <section class="rounded-2xl border border-emerald-300 bg-emerald-50 p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h2 class="text-base font-bold text-emerald-950">Ongoing Audio {{ Str::plural('Call', $ongoingMeetings->count()) }}</h2>
                    </div>
                    <span class="rounded-full bg-emerald-200/80 px-2.5 py-0.5 text-xs font-semibold text-emerald-900">
                        Anyone in {{ $team->name }} can join
                    </span>
                </div>

                <div class="space-y-3">
                    @foreach ($ongoingMeetings as $meeting)
                        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-emerald-200 bg-white px-4 py-3.5">
                            <div>
                                <p class="text-sm font-bold text-slate-900">{{ $meeting->title }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Started {{ $meeting->started_at?->diffForHumans() ?? 'just now' }}
                                    &middot; Host: {{ $meeting->creator?->name }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <a
                                    href="{{ route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]) }}"
                                    class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500"
                                >
                                    Join Audio Call
                                </a>
                                <form method="POST" action="{{ route('teams.meetings.end', ['team' => $team, 'meeting' => $meeting]) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                                    >
                                        End Call
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Schedule / Start Instant Audio Call --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-bold text-slate-900">Meetings &amp; Audio Calls</h1>
            <p class="mt-1 text-xs text-slate-500">
                Schedule upcoming team meetings or start an instant in-app audio call (powered by Jitsi Meet, no video) with shared meeting notes.
            </p>

            <form method="POST" action="{{ route('teams.meetings.store', $team) }}" class="mt-5 space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="meeting-title" class="mb-1.5 block text-xs font-semibold text-slate-700">Meeting title</label>
                        <input
                            id="meeting-title"
                            name="title"
                            type="text"
                            required
                            maxlength="160"
                            value="{{ old('title') }}"
                            placeholder="e.g., Weekly Sprint Sync"
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                    </div>

                    <div>
                        <label for="meeting-scheduled-at" class="mb-1.5 block text-xs font-semibold text-slate-700">Date &amp; time</label>
                        <input
                            id="meeting-scheduled-at"
                            name="scheduled_at"
                            type="datetime-local"
                            value="{{ old('scheduled_at', now()->addHour()->format('Y-m-d\TH:i')) }}"
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2.5 pt-1">
                    <button
                        type="submit"
                        name="start_now"
                        value="0"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
                    >
                        Schedule Meeting
                    </button>
                    <button
                        type="submit"
                        name="start_now"
                        value="1"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500 cursor-pointer"
                    >
                        Start Instant Audio Call
                    </button>
                </div>
            </form>
        </section>

        {{-- Upcoming Scheduled Meetings --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="text-lg font-bold text-slate-900">Scheduled Meetings</h2>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                    {{ $scheduledMeetings->count() }}
                </span>
            </div>

            @if ($scheduledMeetings->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
                    No upcoming meetings scheduled yet.
                </p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($scheduledMeetings as $meeting)
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-slate-900">{{ $meeting->title }}</p>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $meeting->statusBadgeClasses() }}">
                                        {{ $meeting->statusLabel() }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ $meeting->scheduled_at->format('D, M j, Y · g:i A') }}
                                    &middot; Created by {{ $meeting->creator?->name }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <form method="POST" action="{{ route('teams.meetings.start', ['team' => $team, 'meeting' => $meeting]) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="rounded-lg bg-teal-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                                    >
                                        Start &amp; Join Call
                                    </button>
                                </form>

                                <a
                                    href="{{ route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]) }}"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    Notes
                                </a>

                                @if ((int) $meeting->created_by === (int) $user->id || $team->isOwnedBy($user))
                                    <form method="POST" action="{{ route('teams.meetings.destroy', ['team' => $team, 'meeting' => $meeting]) }}" onsubmit="return confirm('Delete this meeting?');">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                                        >
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Past / Ended Meetings & Notes --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="text-lg font-bold text-slate-900">Past Meetings &amp; Notes</h2>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                    {{ $endedMeetings->count() }}
                </span>
            </div>

            @if ($endedMeetings->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
                    Ended meetings and saved notes will appear here.
                </p>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($endedMeetings as $meeting)
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-slate-900">{{ $meeting->title }}</p>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $meeting->statusBadgeClasses() }}">
                                        {{ $meeting->statusLabel() }}
                                    </span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Ended {{ $meeting->ended_at?->format('M j, Y · g:i A') ?? $meeting->scheduled_at->format('M j, Y') }}
                                </p>
                                <p class="mt-1 line-clamp-2 text-xs text-slate-600">
                                    {{ $meeting->notes ? \Illuminate\Support\Str::limit($meeting->notes, 160) : 'No meeting notes recorded.' }}
                                </p>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <a
                                    href="{{ route('teams.meetings.show', ['team' => $team, 'meeting' => $meeting]) }}"
                                    class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    View / Edit Notes
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
