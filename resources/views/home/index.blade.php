@extends('layouts.app')

@section('title', 'Home')

@section('content')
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

        {{-- Unified Weekly Summary Card --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                    Welcome Back, {{ $user->name }}
                </h1>

                <div class="flex items-center gap-2.5">
                    <form method="POST" action="{{ route('ai-updates.generate') }}">
                        @csrf
                        <input type="hidden" name="scope" value="combined">
                        @if ($selectedTeam)
                            <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">
                        @endif
                        <button
                            type="submit"
                            aria-label="Refresh summary"
                            title="Refresh summary"
                            class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 shadow-xs transition hover:bg-slate-50 hover:text-teal-700 cursor-pointer"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </button>
                    </form>

                    <a
                        href="{{ route('teams.index') }}"
                        class="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                    >
                        <span>Open Teams Workspace</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-5 space-y-4">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">AI summary</h2>
                <p class="text-sm leading-relaxed text-slate-800">{{ $individualUpdate->summary }}</p>

                @if ($mergedSummaryItems->isNotEmpty())
                    <ul class="space-y-2 border-t border-slate-200/80 pt-4 text-sm text-slate-700">
                        @foreach ($mergedSummaryItems as $item)
                            <li class="flex items-start gap-2.5">
                                <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-teal-600" aria-hidden="true"></span>
                                <span>{{ $item }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{-- Two-Column Grid: Checklist + Pending Tasks --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Left: Checklist (Notifications, Unread Messages, New Manager Feedback) --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="text-xl font-bold text-slate-900">Checklist</h2>
                    @if ($checklistAlerts->isNotEmpty())
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                            {{ $checklistAlerts->count() }}
                        </span>
                    @endif
                </div>

                @if ($checklistAlerts->isEmpty())
                    <div class="flex min-h-[220px] flex-1 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                        <p class="text-sm font-semibold text-slate-500">No alerts</p>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($checklistAlerts as $alert)
                            <a
                                href="{{ $alert['url'] }}"
                                class="block rounded-lg px-2 py-3 transition hover:bg-slate-50"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $alert['badge_classes'] }}">
                                        {{ $alert['kind'] }}
                                    </span>
                                    <span class="text-[11px] text-slate-400">
                                        {{ $alert['time']?->diffForHumans() }}
                                    </span>
                                </div>
                                <p class="mt-1.5 truncate text-sm font-semibold text-slate-900">{{ $alert['title'] }}</p>
                                @if ($alert['meta'])
                                    <p class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ $alert['meta'] }}</p>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Right: Pending Tasks (Assigned Tasks Across All Teams) --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="text-xl font-bold text-slate-900">Pending Tasks</h2>
                    @if ($pendingTasks->isNotEmpty())
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                            {{ $pendingTasks->count() }}
                        </span>
                    @endif
                </div>

                @if ($pendingTasks->isEmpty())
                    <div class="flex min-h-[220px] flex-1 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                        <p class="text-sm font-semibold text-slate-500">No new tasks</p>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($pendingTasks as $task)
                            <a
                                href="{{ route('teams.projects.show', ['team' => $task->team_id, 'project' => $task->project_id]) }}"
                                class="flex items-start justify-between gap-3 rounded-lg px-2 py-3 transition hover:bg-slate-50"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $task->title }}</p>
                                    <p class="mt-0.5 truncate text-xs text-slate-500">
                                        {{ $task->team?->name }} &middot; {{ $task->project?->name }}
                                        @if ($task->assignee)
                                            &middot; {{ (int) $task->assigned_to === (int) auth()->id() ? 'You' : $task->assignee->name }}
                                        @else
                                            &middot; Unassigned
                                        @endif
                                    </p>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $task->statusBadgeClasses() }}">
                                            {{ $task->statusLabel() }}
                                        </span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $task->priorityBadgeClasses() }}">
                                            {{ $task->priorityLabel() }}
                                        </span>
                                    </div>
                                </div>

                                @if ($task->due_date)
                                    <span class="shrink-0 text-xs font-semibold {{ $task->isOverdue() ? 'text-rose-600' : 'text-slate-500' }}">
                                        {{ $task->isOverdue() ? 'Overdue · ' : '' }}{{ $task->due_date->format('M j') }}
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
