@if (isset($ongoingMeeting) && $ongoingMeeting && isset($currentTeam) && $currentTeam)
    <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 px-5 py-3.5 shadow-sm">
        <div class="flex items-center gap-3 min-w-0">
            <span class="inline-flex h-3 w-3 shrink-0 rounded-full bg-emerald-500 animate-pulse"></span>
            <div class="min-w-0">
                <p class="truncate text-sm font-bold text-emerald-950">
                    Audio call ongoing: {{ $ongoingMeeting->title }}
                </p>
                <p class="text-xs text-emerald-800">
                    Started {{ $ongoingMeeting->started_at?->diffForHumans() ?? 'just now' }} &middot; Anyone in {{ $currentTeam->name }} can join
                </p>
            </div>
        </div>
        <a
            href="{{ route('teams.meetings.show', ['team' => $currentTeam, 'meeting' => $ongoingMeeting]) }}"
            class="shrink-0 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500"
        >
            Join Audio Call
        </a>
    </section>
@endif
