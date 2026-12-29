@extends('layouts.app')

@section('title', 'Employee Personal Dashboard — ' . $team->name)

@section('content')
    @php
        $kpis = $report['kpis'];
        $personalBoard = $report['personal_board'];
        $columns = [
            \App\Models\Task::STATUS_TODO => ['label' => 'To Do', 'header' => 'text-slate-900', 'empty' => 'No queued tasks assigned to you.'],
            \App\Models\Task::STATUS_DOING => ['label' => 'Doing', 'header' => 'text-amber-800', 'empty' => 'Nothing currently in progress.'],
            \App\Models\Task::STATUS_DONE => ['label' => 'Done', 'header' => 'text-emerald-800', 'empty' => 'No completed tasks yet.'],
        ];
    @endphp

    <div class="space-y-6">
        {{-- Top Bar: Back + Exports --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('teams.analytics.export.sheets', $team) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500"
                >
                    <span>Open in Google Sheets</span>
                </a>
                <a
                    href="{{ route('teams.analytics.export.csv', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
                >
                    <span>Export CSV</span>
                </a>
                <a
                    href="{{ route('teams.analytics.print', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-slate-800"
                >
                    <span>Print / Save as PDF</span>
                </a>
            </div>
        </div>

        @if ($errors->has('google'))
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3 text-xs font-semibold text-rose-700" role="alert">
                {{ $errors->first('google') }}
            </div>
        @endif

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        {{-- Header --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-700">
                        Employee Personal Dashboard &middot; {{ $team->name }} &middot; {{ $report['role'] }}
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">My Tasks, Deadlines &amp; Contribution</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Your tasks this week, upcoming deadlines across all joined projects, personal contribution trend, and To Do / Doing / Done board.
                    </p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                    Workload: {{ $kpis['workload_level'] }}
                </span>
            </div>
        </section>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tasks This Week</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['tasks_this_week'] }}</p>
                <p class="mt-1 text-xs text-slate-500">due this week across all projects</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Upcoming Deadlines</p>
                <p class="mt-2 text-3xl font-bold {{ $kpis['tasks_overdue'] > 0 ? 'text-rose-600' : 'text-slate-900' }}">
                    {{ $kpis['upcoming_deadlines_count'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    <span class="{{ $kpis['tasks_overdue'] > 0 ? 'font-semibold text-rose-600' : '' }}">{{ $kpis['tasks_overdue'] }} overdue</span>
                    &middot; {{ $kpis['tasks_remaining'] }} left total
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Completed Tasks</p>
                <p class="mt-2 text-3xl font-bold text-emerald-600">{{ $kpis['tasks_completed_this_week'] }} <span class="text-base font-medium text-slate-400">this week</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['tasks_done'] }} / {{ $kpis['tasks_total'] }} completed overall</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Teams &amp; Projects</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['assigned_projects_total'] }}</p>
                <p class="mt-1 text-xs text-slate-500">across {{ $kpis['joined_teams_total'] }} joined {{ Str::plural('team', $kpis['joined_teams_total']) }}</p>
            </div>
        </section>

        {{-- 2-Column Focus: My Tasks This Week + Upcoming Deadlines Across All Projects --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- My Tasks This Week --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">My Tasks This Week</h2>
                        <p class="text-xs text-slate-500">Assigned tasks due between {{ now()->startOfWeek()->format('M j') }} and {{ now()->endOfWeek()->format('M j') }}.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                        {{ $report['my_tasks_this_week']->count() }}
                    </span>
                </div>

                @if ($report['my_tasks_this_week']->isEmpty())
                    <div class="flex min-h-[140px] items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-xs text-slate-500">
                        No assigned tasks due this week.
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($report['my_tasks_this_week'] as $task)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-sm font-semibold text-slate-900">{{ $task->title }}</p>
                                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $task->priorityBadgeClasses() }}">{{ $task->priorityLabel() }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $task->team?->name }} &middot; {{ $task->project?->name }}
                                        @if ($task->due_date)
                                            &middot; <span class="{{ $task->isOverdue() ? 'font-semibold text-rose-600' : '' }}">{{ $task->due_date->format('D, M j') }}</span>
                                        @endif
                                    </p>
                                </div>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $task->statusBadgeClasses() }}">
                                    {{ $task->statusLabel() }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Upcoming Deadlines Across All Projects --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Upcoming Deadlines (All Projects)</h2>
                        <p class="text-xs text-slate-500">Incomplete assigned tasks across every team you&rsquo;ve joined.</p>
                    </div>
                    <span class="rounded-full {{ $kpis['tasks_overdue'] > 0 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700' }} px-2.5 py-0.5 text-xs font-semibold">
                        {{ $report['upcoming_deadlines']->count() }}
                    </span>
                </div>

                @if ($report['upcoming_deadlines']->isEmpty())
                    <div class="flex min-h-[140px] items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-xs text-slate-500">
                        All caught up — no upcoming task deadlines!
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($report['upcoming_deadlines'] as $task)
                            @php
                                $overdue = $task->isOverdue();
                                $dueToday = ! $overdue && $task->due_date?->isToday();
                            @endphp
                            <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ $task->title }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ $task->team?->name }} &middot; {{ $task->project?->name }}</p>
                                </div>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $overdue ? 'bg-rose-100 text-rose-700' : ($dueToday ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') }}">
                                    {{ $overdue ? 'Overdue · ' : ($dueToday ? 'Today · ' : '') }}{{ $task->due_date->format('M j, Y') }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        {{-- My Own Contribution Trend (8 Weeks) --}}
        @include('analytics.partials.trend-chart', [
            'title' => 'My Contribution Trend (8 Weeks)',
            'trend' => $report['trend'],
            'comparison' => $report['trend_comparison'],
            'showJoined' => false,
        ])

        {{-- Personal To Do / Doing / Done Board (All Assigned Tasks Across Projects) --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">My To Do / Doing / Done Board</h2>
                    <p class="mt-1 text-xs text-slate-500">All tasks assigned to you across your joined projects. Move cards between columns as you progress.</p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                    {{ $kpis['tasks_done'] }} done &middot; {{ $kpis['tasks_remaining'] }} remaining
                </span>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                @foreach ($columns as $statusKey => $meta)
                    @php
                        $colTasks = $personalBoard[$statusKey];
                    @endphp
                    <div class="flex flex-col rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="text-sm font-bold {{ $meta['header'] }}">{{ $meta['label'] }}</h3>
                            <span class="rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                {{ $colTasks->count() }}
                            </span>
                        </div>

                        <div class="flex-1 space-y-2.5">
                            @forelse ($colTasks as $task)
                                @php
                                    $overdue = $task->isOverdue();
                                @endphp
                                <article class="rounded-lg border {{ $overdue ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 shadow-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="text-xs font-bold leading-snug text-slate-900">{{ $task->title }}</p>
                                        <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $task->priorityBadgeClasses() }}">
                                            {{ $task->priorityLabel() }}
                                        </span>
                                    </div>

                                    <p class="mt-1.5 text-[11px] text-slate-500">
                                        {{ $task->team?->name }} &middot; {{ $task->project?->name }}
                                    </p>

                                    @if ($task->due_date)
                                        <p class="mt-1 text-[11px] font-semibold {{ $overdue ? 'text-rose-600' : 'text-slate-600' }}">
                                            {{ $overdue ? 'Overdue · ' : 'Due ' }}{{ $task->due_date->format('M j, Y') }}
                                        </p>
                                    @endif

                                    <div class="mt-2.5 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-2">
                                        @foreach (\App\Models\Task::STATUSES as $targetStatus => $targetLabel)
                                            @if ($targetStatus !== $task->status)
                                                <form method="POST" action="{{ route('teams.projects.tasks.status', ['team' => $task->team_id, 'project' => $task->project_id, 'task' => $task]) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="status" value="{{ $targetStatus }}">
                                                    <button
                                                        type="submit"
                                                        class="rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 transition hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700 cursor-pointer"
                                                    >
                                                        &rarr; {{ $targetLabel }}
                                                    </button>
                                                </form>
                                            @endif
                                        @endforeach
                                    </div>
                                </article>
                            @empty
                                <div class="flex min-h-[110px] items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white px-3 py-5 text-center text-xs text-slate-400">
                                    {{ $meta['empty'] }}
                                </div>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Assigned Projects Table --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 border-b border-slate-100 pb-4 text-lg font-bold text-slate-900">
                My Projects in {{ $team->name }}
            </h2>

            @if ($report['project_rows']->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500">
                    You are not assigned to any projects under {{ $team->name }} yet.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[540px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Project</th>
                                <th class="pb-3 pr-4">Status</th>
                                <th class="pb-3 pr-4">Health</th>
                                <th class="pb-3">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($report['project_rows'] as $row)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('teams.projects.show', ['team' => $team, 'project' => $row['project']]) }}" class="font-semibold text-slate-900 hover:text-teal-700">
                                            {{ $row['project']->name }}
                                        </a>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['project']->statusBadgeClasses() }}">
                                            {{ $row['project']->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['health_badge'] }}">
                                            {{ $row['health'] }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-xs text-slate-600">{{ $row['project']->deadline?->format('M j, Y') ?? 'No deadline' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
