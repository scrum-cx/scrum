@php
    $teamMessages = $sidebarTeamMessages ?? collect();
    $dmPreviews = $sidebarDmPreviews ?? collect();
    $hasTeam = isset($currentTeam) && $currentTeam;
@endphp

<aside class="flex h-full flex-col rounded-2xl border border-slate-200 bg-slate-200/70 p-5 shadow-sm">
    <div class="mb-5 flex items-center justify-between">
        <h3 class="text-lg font-bold text-slate-900">Messages</h3>
        @if ($hasTeam)
            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">Live</span>
        @endif
    </div>

    <div class="flex-1 space-y-5">
        {{-- Team Channel Preview --}}
        <div>
            <h4 class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">Team</h4>
            @if ($hasTeam)
                <a
                    href="{{ route('teams.messages.index', $currentTeam) }}"
                    class="block rounded-xl border border-slate-300/80 bg-white p-3.5 text-left transition hover:border-teal-400 hover:shadow-xs"
                >
                    @if ($teamMessages->isEmpty())
                        <p class="text-sm font-semibold text-slate-700"># {{ $currentTeam->name }}</p>
                        <p class="mt-1 text-xs text-slate-400">No team messages yet — start the conversation.</p>
                    @else
                        <div class="space-y-2">
                            @foreach ($teamMessages as $msg)
                                <div class="text-xs">
                                    <span class="font-semibold text-slate-800">{{ $msg->sender?->name }}:</span>
                                    <span class="text-slate-600">{{ \Illuminate\Support\Str::limit($msg->previewText(), 60) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </a>
            @else
                <div class="rounded-xl border border-dashed border-slate-300 bg-white/80 p-4 text-xs text-slate-400">
                    Join or create a team to start messaging.
                </div>
            @endif
        </div>

        {{-- DMs Preview --}}
        <div>
            <h4 class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">DMs</h4>
            @if ($hasTeam && $dmPreviews->isNotEmpty())
                <div class="space-y-2">
                    @foreach ($dmPreviews as $dm)
                        @php
                            $partner = (int) $dm->sender_id === (int) auth()->id() ? $dm->recipient : $dm->sender;
                        @endphp
                        @if ($partner)
                            <a
                                href="{{ route('teams.messages.index', ['team' => $currentTeam, 'dm' => $partner->id]) }}"
                                class="block rounded-xl border border-slate-300/80 bg-white p-3 text-left transition hover:border-teal-400 hover:shadow-xs"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate text-xs font-bold text-slate-900">{{ $partner->name }}</span>
                                    <span class="shrink-0 text-[10px] text-slate-400">{{ $dm->created_at?->format('M j') }}</span>
                                </div>
                                <p class="mt-0.5 truncate text-xs text-slate-500">
                                    {{ $dm->previewText() }}
                                </p>
                            </a>
                        @endif
                    @endforeach
                </div>
            @elseif ($hasTeam)
                <a
                    href="{{ route('teams.messages.index', $currentTeam) }}"
                    class="block rounded-xl border border-dashed border-slate-300 bg-white/90 p-4 text-left transition hover:border-teal-400 hover:bg-white"
                >
                    <p class="text-sm font-semibold text-slate-700">Recent DMs</p>
                    <p class="mt-1 text-xs text-slate-400">No direct messages yet. Click to message a teammate.</p>
                </a>
            @else
                <div class="rounded-xl border border-dashed border-slate-300 bg-white/80 p-4 text-xs text-slate-400">
                    No direct messages yet.
                </div>
            @endif
        </div>
    </div>

    <div class="mt-6 border-t border-slate-300/80 pt-4">
        @if ($hasTeam)
            <a
                href="{{ route('teams.messages.index', $currentTeam) }}"
                class="block w-full rounded-lg bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-slate-800"
            >
                Show all messages
            </a>
        @else
            <span class="block w-full rounded-lg bg-slate-400 px-4 py-2.5 text-center text-sm font-semibold text-white">
                Show all messages
            </span>
        @endif
    </div>
</aside>
