@extends('layouts.app')

@section('title', 'Home')

@section('content')
    @php
        $showingTeam = $summaryTab === 'team' && $selectedTeam && $teamUpdate;
        $activeUpdate = $showingTeam ? $teamUpdate : $individualUpdate;
    @endphp

    <div class="space-y-6">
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

        {{-- Top AI Summary / Welcome Card (Image 2 + PDF p.2 + Feature #13) --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $user->isManager() ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                            {{ $user->roleLabel() }} Account
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $activeUpdate->sourceBadgeClasses() }}">
                            {{ $activeUpdate->sourceLabel() }}
                        </span>
                        @if (! $geminiConfigured)
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-medium text-amber-800">
                                Add GEMINI_API_KEY in .env for live Gemini AI
                            </span>
                        @endif
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                        Welcome Back, {{ $user->name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Auto-generated weekly summary from tasks, deadlines, meeting notes, and check-ins.
                    </p>
                </div>

                <a
                    href="{{ route('teams.index') }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                >
                    <span>Open Teams Workspace</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            {{-- Summary Scope Switcher & Generate Button --}}
            <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <nav class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1" aria-label="AI Summary scope">
                        <a
                            href="{{ route('home', ['summary_tab' => 'individual']) }}"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold transition {{ ! $showingTeam ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            My Weekly Summary
                        </a>
                        @if ($selectedTeam)
                            <a
                                href="{{ route('home', ['summary_tab' => 'team', 'summary_team' => $selectedTeam->id]) }}"
                                class="rounded-md px-3 py-1.5 text-xs font-semibold transition {{ $showingTeam ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                            >
                                Team Weekly Summary
                            </a>
                        @endif
                    </nav>

                    @if ($showingTeam && $teams->count() > 1)
                        <form method="GET" action="{{ route('home') }}" class="flex items-center gap-1.5">
                            <input type="hidden" name="summary_tab" value="team">
                            <select
                                name="summary_team"
                                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700"
                            >
                                @foreach ($teams as $teamOption)
                                    <option value="{{ $teamOption->id }}" @selected($selectedTeam->id === $teamOption->id)>
                                        {{ $teamOption->name }}
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-lg border border-slate-200 bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 cursor-pointer">
                                View
                            </button>
                        </form>
                    @endif
                </div>

                <form method="POST" action="{{ route('ai-updates.generate') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="scope" value="{{ $showingTeam ? 'team' : 'individual' }}">
                    @if ($showingTeam)
                        <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">
                    @endif
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-teal-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                    >
                        <span>{{ $geminiConfigured ? 'Refresh with Gemini AI' : 'Refresh Summary' }}</span>
                    </button>
                </form>
            </div>

            {{-- Active Summary Body --}}
            <div class="mt-5 space-y-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 sm:p-5">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                        <span class="font-bold uppercase tracking-wider text-slate-700">
                            {{ $showingTeam ? "Team Summary — {$selectedTeam->name}" : 'Individual Summary' }}
                        </span>
                        <span>
                            Week of {{ $activeUpdate->week_start->format('M j, Y') }}
                            &middot; Updated {{ $activeUpdate->generated_at?->diffForHumans() ?? 'just now' }}
                        </span>
                    </div>
                    <p class="text-sm leading-relaxed text-slate-800">{{ $activeUpdate->summary }}</p>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    {{-- Highlights --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-emerald-700">Highlights</h3>
                        <ul class="space-y-1.5 text-xs text-slate-700">
                            @forelse ($activeUpdate->highlights ?? [] as $item)
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5 text-emerald-600">&bull;</span>
                                    <span>{{ $item }}</span>
                                </li>
                            @empty
                                <li class="text-slate-400">No highlights recorded yet.</li>
                            @endforelse
                        </ul>
                    </div>

                    {{-- Suggested Next Steps --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-sky-700">Suggested Next Steps</h3>
                        <ul class="space-y-1.5 text-xs text-slate-700">
                            @forelse ($activeUpdate->suggested_next_steps ?? [] as $step)
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5 text-sky-600">&rarr;</span>
                                    <span>{{ $step }}</span>
                                </li>
                            @empty
                                <li class="text-slate-400">No next steps suggested yet.</li>
                            @endforelse
                        </ul>
                    </div>

                    {{-- Deadline Alerts & Risks --}}
                    <div class="rounded-xl border {{ ! empty($activeUpdate->risks) ? 'border-rose-200 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-4">
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wider {{ ! empty($activeUpdate->risks) ? 'text-rose-700' : 'text-slate-600' }}">Deadline Alerts &amp; Risks</h3>
                        <ul class="space-y-1.5 text-xs text-slate-700">
                            @forelse ($activeUpdate->risks ?? [] as $risk)
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5 text-rose-600">!</span>
                                    <span>{{ $risk }}</span>
                                </li>
                            @empty
                                <li class="text-emerald-700">No deadline collisions or blockers flagged.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        {{-- Two-Column Grid Matching Home Wireframe (Checklist + Pending Tasks) --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Left: Checklist --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Checklist</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Onboarding checklist, pending task alerts, and unread messages from all teams.
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                        Placeholder
                    </span>
                </div>

                <div class="flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                    <svg class="mb-3 h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    <p class="text-sm font-semibold text-slate-600">No checklist items or alerts yet</p>
                    <p class="mt-1 max-w-xs text-xs text-slate-500">
                        Pending notifications, onboarding steps, and unread messages across all teams will appear here once Feature #1 (Onboarding) is implemented.
                    </p>
                </div>
            </section>

            {{-- Right: Pending Tasks --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Pending Tasks</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Undone tasks assigned across all teams and projects.
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                        Placeholder
                    </span>
                </div>

                <div class="flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                    <svg class="mb-3 h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <p class="text-sm font-semibold text-slate-600">No pending tasks yet</p>
                    <p class="mt-1 max-w-xs text-xs text-slate-500">
                        Your undone tasks and upcoming deadlines from all teams will be listed here once Home task widgets are connected.
                    </p>
                </div>
            </section>
        </div>
    </div>
@endsection
