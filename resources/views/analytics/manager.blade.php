@extends('layouts.app')

@section('title', 'Analytics Dashboard — ' . $team->name)

@section('content')
    @php
        $kpis = $report['kpis'];
        $healthBadge = match (true) {
            $kpis['health_score'] >= 80 => 'bg-emerald-100 text-emerald-700',
            $kpis['health_score'] >= 55 => 'bg-amber-100 text-amber-800',
            default => 'bg-rose-100 text-rose-700',
        };
        $maxWorkload = max(1, (int) $report['member_rows']->max('assigned_projects'));
    @endphp

    <div class="space-y-6">
        {{-- Top Bar: Back + Tabs + Exports --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('teams.show', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Team</span>
                </a>

                <nav class="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-xs" aria-label="Analytics scope">
                    <a
                        href="{{ route('teams.analytics.index', $team) }}"
                        class="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white"
                    >
                        Team Health
                    </a>
                    <a
                        href="{{ route('analytics.company') }}"
                        class="rounded-md px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                    >
                        Company-Wide Overview
                    </a>
                </nav>
            </div>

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

        {{-- Header --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                        Manager Admin Analytics &middot; {{ $team->name }}
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Team Health &amp; Monitoring</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Health score combines active-member ratio (50%) and on-time project ratio (50%).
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
                    <strong>Live Task Metrics Active:</strong> Showing {{ $kpis['tasks_done'] }} completed, {{ $kpis['tasks_remaining'] }} remaining, and {{ $kpis['tasks_overdue'] }} overdue task(s) across {{ $team->name }}.
                </div>
            @endif
        </section>

        {{-- KPI Summary Cards --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Team Health Score</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['health_score'] }}%</p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['health_label'] }}</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Members</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['active_members'] }} <span class="text-base font-medium text-slate-400">/ {{ $kpis['total_members'] }}</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $kpis['non_owner_members'] }} non-owner members</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Inactive Alerts</p>
                <p class="mt-2 text-3xl font-bold {{ $kpis['inactive_alerts'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                    {{ $kpis['inactive_alerts'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">Members needing assignment or follow-up</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Projects</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $kpis['active_projects'] }} <span class="text-base font-medium text-slate-400">active</span></p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $kpis['completed_projects'] }} completed &middot;
                    <span class="{{ $kpis['overdue_projects'] > 0 ? 'font-semibold text-rose-600' : '' }}">{{ $kpis['overdue_projects'] }} overdue</span>
                </p>
            </div>
        </section>

        {{-- Inactive-Member Alerts --}}
        <section class="rounded-2xl border {{ $report['inactive_alerts']->isNotEmpty() ? 'border-rose-200 bg-rose-50/50' : 'border-emerald-200 bg-emerald-50/50' }} p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold {{ $report['inactive_alerts']->isNotEmpty() ? 'text-rose-900' : 'text-emerald-900' }}">
                        Inactive-Member Alerts ({{ $report['inactive_alerts']->count() }})
                    </h2>
                    <p class="mt-0.5 text-xs {{ $report['inactive_alerts']->isNotEmpty() ? 'text-rose-700' : 'text-emerald-700' }}">
                        {{ $report['inactive_alerts']->isNotEmpty()
                            ? 'These members currently have no active project assignments or need attention.'
                            : 'All team members are currently assigned to active projects.' }}
                    </p>
                </div>

                @if ($report['inactive_alerts']->isNotEmpty())
                    <a
                        href="{{ route('teams.members.index', $team) }}"
                        class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-50"
                    >
                        Manage Members
                    </a>
                @endif
            </div>

            @if ($report['inactive_alerts']->isNotEmpty())
                <div class="mt-4 divide-y divide-rose-200/70 rounded-xl border border-rose-200 bg-white">
                    @foreach ($report['inactive_alerts'] as $alert)
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900">
                                    {{ $alert['user']->name }}
                                    <span class="ml-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $alert['role'] }}</span>
                                </p>
                                <p class="text-xs text-rose-700">{{ $alert['health_reason'] }}</p>
                            </div>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $alert['health_status'] === 'inactive' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                {{ $alert['health_status'] === 'inactive' ? 'Inactive' : 'Less Active' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 8-Week Team Productivity Trend Chart --}}
        @include('analytics.partials.trend-chart', [
            'title' => 'Team Productivity Trend (8 Weeks)',
            'trend' => $report['trend'],
            'comparison' => $report['trend_comparison'],
            'showJoined' => true,
        ])

        {{-- Member Activity & Workload Breakdown --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">Member Activity &amp; Workload</h2>
                <p class="mt-1 text-xs text-slate-500">Project load and engagement status per member in {{ $team->name }}.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <th class="pb-3 pr-4">Member</th>
                            <th class="pb-3 pr-4">Role</th>
                            <th class="pb-3 pr-4">Status</th>
                            <th class="pb-3 pr-4">Workload</th>
                            <th class="pb-3 pr-4">Tasks (Done / Left)</th>
                            <th class="pb-3 pr-4">Projects (Active / Done / Overdue)</th>
                            <th class="pb-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report['member_rows'] as $row)
                            @php
                                $statusClasses = match ($row['health_status']) {
                                    'inactive' => 'bg-rose-100 text-rose-700',
                                    'less_active' => 'bg-amber-100 text-amber-800',
                                    default => 'bg-emerald-100 text-emerald-700',
                                };
                                $barWidth = $row['assigned_projects'] > 0
                                    ? max(8, (int) round(($row['assigned_projects'] / $maxWorkload) * 100))
                                    : 0;
                            @endphp
                            <tr>
                                <td class="py-3 pr-4">
                                    <p class="font-semibold text-slate-900">{{ $row['user']->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $row['user']->email }}</p>
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ $row['role'] }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $statusClasses }}">
                                        {{ ucfirst(str_replace('_', ' ', $row['health_status'])) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-20 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-teal-600" style="width: {{ $barWidth }}%"></div>
                                        </div>
                                        <span class="text-xs font-semibold text-slate-700">{{ $row['workload_level'] }}</span>
                                    </div>
                                </td>
                                <td class="py-3 pr-4 text-xs font-semibold text-slate-700">
                                    {{ $row['tasks_completed'] }} / {{ $row['tasks_remaining'] }}
                                </td>
                                <td class="py-3 pr-4 text-xs font-semibold text-slate-700">
                                    {{ $row['active_projects'] }} / {{ $row['completed_projects'] }} /
                                    <span class="{{ $row['overdue_projects'] > 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $row['overdue_projects'] }}</span>
                                </td>
                                <td class="py-3 text-xs text-slate-500">{{ $row['health_reason'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Team Project Health Table --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Team Project Health</h2>
                    <p class="mt-1 text-xs text-slate-500">All projects under {{ $team->name }} with deadline status.</p>
                </div>
                <a
                    href="{{ route('teams.projects.create', $team) }}"
                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800"
                >
                    + New Project
                </a>
            </div>

            @if ($report['project_rows']->isEmpty())
                <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-sm text-slate-500">
                    No projects under {{ $team->name }} yet.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[600px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">Project</th>
                                <th class="pb-3 pr-4">Status</th>
                                <th class="pb-3 pr-4">Health</th>
                                <th class="pb-3 pr-4">Members</th>
                                <th class="pb-3">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($report['project_rows'] as $row)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('teams.projects.settings', ['team' => $team, 'project' => $row['project']]) }}" class="font-semibold text-slate-900 hover:text-teal-700">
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
                                    <td class="py-3 pr-4 text-xs font-semibold text-slate-700">{{ $row['members_count'] }}</td>
                                    <td class="py-3 text-xs text-slate-600">
                                        {{ $row['project']->deadline?->format('M j, Y') ?? 'No deadline' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
