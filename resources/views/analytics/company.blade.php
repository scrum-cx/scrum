@extends('layouts.app')

@section('title', 'Company-Wide Admin Analytics')

@section('content')
    @php
        $kpis = $report['kpis'];
        $healthBadge = match (true) {
            $kpis['total_teams'] === 0 => 'bg-slate-100 text-slate-600',
            $kpis['health_score'] >= 80 => 'bg-emerald-100 text-emerald-700',
            $kpis['health_score'] >= 55 => 'bg-amber-100 text-amber-800',
            default => 'bg-rose-100 text-rose-700',
        };
        $maxUserLoad = max(1, (int) $report['workload_rows']->max('active_projects'));
    @endphp

    <div class="space-y-6">
        {{-- Top Bar: Back + Tabs + Exports --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ $backTeam ? route('teams.show', $backTeam) : route('teams.index') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Team</span>
                </a>

                <nav class="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-xs" aria-label="Analytics scope">
                    @if ($backTeam)
                        <a
                            href="{{ route('teams.analytics.index', $backTeam) }}"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            Team Health
                        </a>
                    @endif
                    <a
                        href="{{ route('analytics.company') }}"
                        class="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white"
                    >
                        Company-Wide Overview
                    </a>
                </nav>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('analytics.company.export.sheets') }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500"
                >
                    <span>Open in Google Sheets</span>
                </a>
                <a
                    href="{{ route('analytics.company.export.csv') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
                >
                    <span>Export CSV</span>
                </a>
                <a
                    href="{{ route('analytics.company.print') }}"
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

        {{-- Header --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                        Admin Analytics &middot; All Owned Teams
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Company-Wide Project &amp; Team Health</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Aggregated monitoring across all teams managed by {{ $user->name }}.
                    </p>
                </div>
                <div class="text-left sm:text-right">
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $healthBadge }}">
                        {{ $kpis['health_score'] }}% &middot; {{ $kpis['health_label'] }}
                    </span>
                    <p class="mt-1 text-[11px] text-slate-400">
                        Updated {{ $report['generated_at']->format('M j, Y g:i A') }}
                    </p>
                </div>
            </div>

            @if ($report['has_task_data'])
                <div class="mt-4 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-xs text-teal-900">
                    <strong>Live Task Metrics Active:</strong> {{ $kpis['tasks_done'] }} completed, {{ $kpis['tasks_remaining'] }} remaining, and {{ $kpis['tasks_overdue'] }} overdue task(s) across all managed teams.
                </div>
            @endif
        </section>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Teams Managed</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['total_teams'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['unique_members'] }} unique members</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Company Projects</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['total_projects'] }}</p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $kpis['active_projects'] }} active &middot; {{ $kpis['completed_projects'] }} done
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Deadline Risk</p>
                <p class="mt-2 text-3xl font-bold {{ $kpis['overdue_projects'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                    {{ $kpis['overdue_projects'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">overdue ({{ $kpis['due_soon_projects'] }} due within 7 days)</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Inactive Alerts</p>
                <p class="mt-2 text-3xl font-bold {{ $kpis['inactive_alerts'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                    {{ $kpis['inactive_alerts'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">across all managed teams</p>
            </div>
        </section>

        {{-- 8-Week Company Productivity Trend --}}
        @include('analytics.partials.trend-chart', [
            'title' => 'Company-Wide Productivity Trend (8 Weeks)',
            'trend' => $report['trend'],
            'comparison' => $report['trend_comparison'],
            'showJoined' => true,
        ])

        {{-- Cross-Team Comparison --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">Team-by-Team Health Comparison</h2>
                <p class="mt-1 text-xs text-slate-500">Click any team name to drill into that team&rsquo;s analytics dashboard.</p>
            </div>

            @if ($report['team_summaries']->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500">
                    You haven&rsquo;t created any teams yet.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Team</th>
                                <th class="pb-3 pr-4">Health</th>
                                <th class="pb-3 pr-4">Members (Active / Total)</th>
                                <th class="pb-3 pr-4">Inactive Alerts</th>
                                <th class="pb-3">Projects (Active / Done / Overdue)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($report['team_summaries'] as $summary)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('teams.analytics.index', $summary['team']) }}" class="font-semibold text-slate-900 hover:text-teal-700">
                                            {{ $summary['team']->name }}
                                        </a>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $summary['health_badge'] }}">
                                            {{ $summary['health_score'] }}% &middot; {{ $summary['health_label'] }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-semibold text-slate-700">
                                        {{ $summary['active_members'] }} / {{ $summary['members_count'] }}
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-semibold {{ $summary['inactive_alerts'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                        {{ $summary['inactive_alerts'] }}
                                    </td>
                                    <td class="py-3 text-xs font-semibold text-slate-700">
                                        {{ $summary['active_projects'] }} / {{ $summary['completed_projects'] }} /
                                        <span class="{{ $summary['overdue_projects'] > 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $summary['overdue_projects'] }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Company-Wide Inactive-Member Alerts --}}
        @if ($report['inactive_alerts']->isNotEmpty())
            <section class="rounded-2xl border border-rose-200 bg-rose-50/50 p-6">
                <h2 class="text-base font-bold text-rose-900">
                    Inactive-Member Alerts Across All Teams ({{ $report['inactive_alerts']->count() }})
                </h2>
                <div class="mt-4 divide-y divide-rose-200/70 rounded-xl border border-rose-200 bg-white">
                    @foreach ($report['inactive_alerts'] as $alert)
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p class="text-sm font-semibold text-slate-900">
                                    {{ $alert['user']->name }}
                                    <span class="ml-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $alert['team']->name }}</span>
                                </p>
                                <p class="text-xs text-rose-700">{{ $alert['health_reason'] }}</p>
                            </div>
                            <a
                                href="{{ route('teams.analytics.index', $alert['team']) }}"
                                class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                            >
                                View Team
                            </a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Cross-Team Workload Distribution --}}
        @if ($report['workload_rows']->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 border-b border-slate-100 pb-4">
                    <h2 class="text-lg font-bold text-slate-900">Workload Trends by Person</h2>
                    <p class="mt-1 text-xs text-slate-500">Active project load aggregated across all teams you manage.</p>
                </div>

                <div class="space-y-3">
                    @foreach ($report['workload_rows'] as $row)
                        @php
                            $width = $row['active_projects'] > 0
                                ? max(8, (int) round(($row['active_projects'] / $maxUserLoad) * 100))
                                : 0;
                        @endphp
                        <div class="grid grid-cols-1 items-center gap-2 sm:grid-cols-12">
                            <div class="sm:col-span-4 min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-900">{{ $row['user']->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ $row['teams_count'] }} {{ Str::plural('team', $row['teams_count']) }}</p>
                            </div>
                            <div class="sm:col-span-6">
                                <div class="h-3 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full {{ $row['workload_level'] === 'Heavy' ? 'bg-rose-500' : ($row['workload_level'] === 'Busy' ? 'bg-amber-500' : 'bg-teal-600') }}" style="width: {{ $width }}%"></div>
                                </div>
                            </div>
                            <div class="sm:col-span-2 text-left sm:text-right text-xs font-semibold text-slate-700">
                                {{ $row['active_projects'] }} active &middot; {{ $row['workload_level'] }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Company-Wide Project Health Table (with live team & health filters) --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Company-Wide Project Health</h2>
                    <p class="mt-1 text-xs text-slate-500">Every project across all teams you manage, prioritized by deadline risk.</p>
                </div>

                @if ($report['project_rows']->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="analytics-team-filter" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700">
                            <option value="all">All teams</option>
                            @foreach ($report['teams'] as $teamOption)
                                <option value="{{ $teamOption->id }}">{{ $teamOption->name }}</option>
                            @endforeach
                        </select>
                        <select id="analytics-health-filter" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700">
                            <option value="all">All health states</option>
                            <option value="Overdue">Overdue</option>
                            <option value="Due Soon">Due Soon</option>
                            <option value="On Track">On Track</option>
                            <option value="Completed">Completed</option>
                            <option value="Archived">Archived</option>
                        </select>
                    </div>
                @endif
            </div>

            @if ($report['project_rows']->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500">
                    No projects have been created across your teams yet.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Project</th>
                                <th class="pb-3 pr-4">Team</th>
                                <th class="pb-3 pr-4">Status</th>
                                <th class="pb-3 pr-4">Health</th>
                                <th class="pb-3 pr-4">Members</th>
                                <th class="pb-3">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($report['project_rows'] as $row)
                                <tr data-project-health-row data-team-id="{{ $row['team']->id }}" data-health="{{ $row['health'] }}">
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('teams.projects.settings', ['team' => $row['team'], 'project' => $row['project']]) }}" class="font-semibold text-slate-900 hover:text-teal-700">
                                            {{ $row['project']->name }}
                                        </a>
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-semibold text-slate-600">{{ $row['team']->name }}</td>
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
                                    <td class="py-3 pr-4 text-xs font-semibold text-slate-700">{{ $row['members_count'] }}</td>
                                    <td class="py-3 text-xs text-slate-600">{{ $row['project']->deadline?->format('M j, Y') ?? 'No deadline' }}</td>
                                </tr>
                            @endforeach
                            <tr id="analytics-project-empty-row" class="hidden">
                                <td colspan="6" class="py-6 text-center text-xs text-slate-500">
                                    No projects match the selected filters.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
