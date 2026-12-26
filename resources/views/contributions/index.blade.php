@extends('layouts.app')

@section('title', 'Contribution Tracking — ' . $team->name)

@section('content')
    @php
        $kpis = $report['kpis'];
        $formula = $report['formula'];
        $selectedProject = $report['selected_project'];
    @endphp

    <div class="space-y-6">
        {{-- Top Bar: Back + Project Filter + Export PDF --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('teams.show', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Team</span>
                </a>

                @if ($report['all_projects']->isNotEmpty())
                    <form method="GET" action="{{ route('teams.contributions.index', $team) }}" class="flex items-center gap-2">
                        <label for="project-filter" class="sr-only">Filter by project</label>
                        <select
                            id="project-filter"
                            name="project"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 focus:border-teal-600 focus:outline-none"
                        >
                            <option value="">All Projects ({{ $report['all_projects']->count() }})</option>
                            @foreach ($report['all_projects'] as $projectOption)
                                <option value="{{ $projectOption->id }}" @selected($selectedProject && $selectedProject->id === $projectOption->id)>
                                    {{ $projectOption->name }}
                                </option>
                            @endforeach
                        </select>
                        <button
                            type="submit"
                            class="rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-200 cursor-pointer"
                        >
                            Filter
                        </button>
                    </form>
                @endif
            </div>

            <a
                href="{{ route('teams.contributions.print', array_filter(['team' => $team, 'project' => $selectedProject?->id])) }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white transition hover:bg-slate-800"
            >
                <span>Export PDF Report</span>
            </a>
        </div>

        {{-- Header & Transparent Scoring Formula --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-700">
                        {{ $team->name }}{{ $selectedProject ? ' · ' . $selectedProject->name : ' · All Projects' }}
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Contribution Tracking &amp; Reporting</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Track project progress, see what each teammate completed and has remaining, and review contribution scores.
                    </p>
                </div>
                <span class="text-xs text-slate-400">
                    Updated {{ $report['generated_at']->format('M j, Y g:i A') }}
                </span>
            </div>

            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                <span class="font-bold text-slate-800">Scoring formula:</span>
                Completed tasks (High: <strong>{{ $formula['high'] }} pts</strong>, Medium: <strong>{{ $formula['medium'] }} pts</strong>, Low: <strong>{{ $formula['low'] }} pts</strong>),
                on-time bonus (<strong>+{{ $formula['on_time_bonus'] }} pt</strong>),
                in-progress <em>Doing</em> task (<strong>{{ $formula['doing'] }} pt</strong>)
                @if (! $selectedProject)
                    , and team group messages (<strong>{{ $formula['message'] }} pt</strong> each, capped at {{ $formula['message_cap'] }} pts; private DMs excluded).
                @else
                    .
                @endif
            </div>
        </section>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Overall Progress</p>
                <p class="mt-2 text-3xl font-bold text-teal-700">{{ $kpis['overall_progress_percent'] }}%</p>
                <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full bg-teal-600" style="width: {{ $kpis['overall_progress_percent'] }}%"></div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tasks Completed</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['done_tasks'] }} <span class="text-base font-medium text-slate-400">/ {{ $kpis['total_tasks'] }}</span></p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $kpis['doing_tasks'] }} doing &middot; {{ $kpis['todo_tasks'] }} to do
                    @if ($kpis['overdue_tasks'] > 0)
                        &middot; <span class="font-semibold text-rose-600">{{ $kpis['overdue_tasks'] }} overdue</span>
                    @endif
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Contributors</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['active_contributors'] }} <span class="text-base font-medium text-slate-400">/ {{ $kpis['total_members'] }}</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['total_points'] }} total contribution pts</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Top Contributor</p>
                @if ($kpis['top_contributor'])
                    <p class="mt-2 truncate text-xl font-bold text-slate-900">{{ $kpis['top_contributor']['user']->name }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $kpis['top_contributor']['contribution_percent'] }}% share ({{ $kpis['top_contributor']['score_points'] }} pts)
                    </p>
                @else
                    <p class="mt-2 text-xl font-bold text-slate-400">No activity yet</p>
                    <p class="mt-1 text-xs text-slate-500">Scores update as tasks move forward</p>
                @endif
            </div>
        </section>

        {{-- Project Progress Section --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">Project Progress</h2>
                <p class="mt-1 text-xs text-slate-500">Completion percentage and task status breakdown for each project.</p>
            </div>

            @if ($report['project_progress']->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500">
                    No projects under {{ $team->name }} yet.
                </p>
            @else
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach ($report['project_progress'] as $row)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-bold text-slate-900">{{ $row['project']->name }}</h3>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $row['members_count'] }} {{ Str::plural('member', $row['members_count']) }}
                                        @if ($row['project']->deadline)
                                            &middot; Due {{ $row['project']->deadline->format('M j, Y') }}
                                        @endif
                                    </p>
                                </div>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['project']->statusBadgeClasses() }}">
                                    {{ $row['progress_percent'] }}%
                                </span>
                            </div>

                            <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                                <div class="h-full rounded-full bg-teal-600 transition-all" style="width: {{ $row['progress_percent'] }}%"></div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-3 text-[11px] font-semibold text-slate-600">
                                <span class="text-emerald-700">{{ $row['done_tasks'] }} Done</span>
                                <span class="text-amber-700">{{ $row['doing_tasks'] }} Doing</span>
                                <span>{{ $row['todo_tasks'] }} To Do</span>
                                @if ($row['overdue_tasks'] > 0)
                                    <span class="text-rose-600">{{ $row['overdue_tasks'] }} Overdue</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Member Contribution Score & Task Breakdown --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">Member Contribution Scores</h2>
                <p class="mt-1 text-xs text-slate-500">Contribution share, points, completed tasks, and remaining workload per teammate.</p>
            </div>

            <div class="space-y-4">
                @foreach ($report['member_scores'] as $index => $row)
                    <article class="rounded-xl border border-slate-200 p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $index === 0 && $row['score_points'] > 0 ? 'bg-teal-600' : 'bg-slate-700' }}">
                                    {{ $row['user']->initials() }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="truncate text-sm font-bold text-slate-900">{{ $row['user']->name }}</p>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{{ $row['role'] }}</span>
                                        @if ($index === 0 && $row['score_points'] > 0)
                                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-800">Top</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $row['tasks_done'] }} completed &middot; {{ $row['tasks_doing'] }} doing &middot; {{ $row['tasks_todo'] }} to do
                                        @if (! $selectedProject)
                                            &middot; {{ $row['team_messages_count'] }} team msg{{ $row['team_messages_count'] === 1 ? '' : 's' }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="text-left sm:text-right shrink-0">
                                <p class="text-lg font-bold text-slate-900">{{ $row['contribution_percent'] }}%</p>
                                <p class="text-xs font-medium text-slate-500">{{ $row['score_points'] }} pts</p>
                            </div>
                        </div>

                        <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full {{ $row['score_points'] > 0 ? 'bg-teal-600' : 'bg-slate-200' }}" style="width: {{ $row['contribution_percent'] }}%"></div>
                        </div>

                        {{-- Completed vs Remaining Task Details --}}
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs font-semibold text-teal-700 hover:text-teal-600">
                                View completed ({{ $row['tasks_done'] }}) &amp; remaining ({{ $row['tasks_remaining'] }}) tasks
                            </summary>

                            <div class="mt-3 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 md:grid-cols-2">
                                <div>
                                    <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-emerald-700">Completed Tasks</p>
                                    @forelse ($row['completed_tasks'] as $task)
                                        <div class="mb-1.5 rounded-lg bg-emerald-50/70 px-3 py-1.5 text-xs text-slate-800">
                                            <span class="font-semibold">{{ $task->title }}</span>
                                            <span class="text-slate-500"> &middot; {{ $task->project?->name }} ({{ $task->priorityLabel() }})</span>
                                        </div>
                                    @empty
                                        <p class="text-xs text-slate-400">No completed tasks yet.</p>
                                    @endforelse
                                </div>

                                <div>
                                    <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-600">Remaining Tasks</p>
                                    @forelse ($row['remaining_tasks'] as $task)
                                        <div class="mb-1.5 rounded-lg bg-slate-50 px-3 py-1.5 text-xs text-slate-800">
                                            <span class="font-semibold">{{ $task->title }}</span>
                                            <span class="text-slate-500">
                                                &middot; {{ $task->project?->name }} ({{ $task->statusLabel() }})
                                                @if ($task->due_date)
                                                    &middot; <span class="{{ $task->isOverdue() ? 'font-semibold text-rose-600' : '' }}">Due {{ $task->due_date->format('M j') }}</span>
                                                @endif
                                            </span>
                                        </div>
                                    @empty
                                        <p class="text-xs text-slate-400">No remaining tasks.</p>
                                    @endforelse
                                </div>
                            </div>
                        </details>
                    </article>
                @endforeach
            </div>
        </section>
    </div>
@endsection
