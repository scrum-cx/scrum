@extends('layouts.app')

@section('title', 'My Analytics — ' . $team->name)

@section('content')
    @php
        $kpis = $report['kpis'];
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
                    href="{{ route('teams.analytics.export.csv', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
                >
                    <span>Export CSV (Google Sheets)</span>
                </a>
                <a
                    href="{{ route('teams.analytics.print', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-slate-800"
                >
                    <span>Print / Save as PDF</span>
                </a>
            </div>
        </div>

        {{-- Header --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-700">
                        Personal Analytics &middot; {{ $team->name }} &middot; {{ $report['role'] }}
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">My Progress &amp; Workload</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Your project assignments, deadlines, and activity trends in {{ $team->name }}.
                    </p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                    Workload: {{ $kpis['workload_level'] }}
                </span>
            </div>

            @if (! $report['has_task_data'])
                <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                    <strong>Project Mode:</strong> Tasks haven&rsquo;t been added yet. Individual task counts (done, left, and completed this week) will appear here automatically once Feature #5 (Tasks) is implemented.
                </div>
            @endif
        </section>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Assigned Projects</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['assigned_projects'] }}</p>
                <p class="mt-1 text-xs text-slate-500">in {{ $team->name }}</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active / Completed</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['active_projects'] }} <span class="text-base font-medium text-slate-400">/ {{ $kpis['completed_projects'] }}</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['archived_projects'] }} archived</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Overdue Deadlines</p>
                <p class="mt-2 text-3xl font-bold {{ $kpis['overdue_projects'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                    {{ $kpis['overdue_projects'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['due_soon_projects'] }} due within 7 days</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">All Teams Joined</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['joined_teams_total'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['assigned_projects_total'] }} total projects across teams</p>
            </div>
        </section>

        {{-- 8-Week Personal Trend --}}
        @include('analytics.partials.trend-chart', [
            'title' => 'My Activity Trend (8 Weeks)',
            'trend' => $report['trend'],
            'comparison' => $report['trend_comparison'],
            'showJoined' => false,
        ])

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
