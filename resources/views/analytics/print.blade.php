<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Scrum Analytics Report — {{ ucfirst($report['scope']) }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-900 antialiased print:bg-white">
    <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 print:max-w-none print:p-0">
        {{-- Non-print action bar --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a
                href="{{ $backUrl }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Analytics</span>
            </a>

            <button
                type="button"
                data-print-trigger
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer"
            >
                Print / Save as PDF
            </button>
        </div>

        <article class="space-y-6 rounded-2xl border border-slate-200 bg-white p-8 shadow-sm print:rounded-none print:border-0 print:p-0 print:shadow-none">
            <header class="border-b border-slate-200 pb-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-teal-700">Scrum &middot; Analytics Report</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">
                    @if ($report['scope'] === 'company')
                        Company-Wide Admin Analytics
                    @elseif ($report['scope'] === 'team')
                        Team Health Report — {{ $report['team']->name }}
                    @else
                        Personal Analytics — {{ $report['member']->name }} ({{ $report['team']->name }})
                    @endif
                </h1>
                <p class="mt-1 text-xs text-slate-500">
                    Generated {{ $report['generated_at']->format('F j, Y g:i A') }}
                    &middot; Prepared for {{ $user->name }} ({{ $user->roleLabel() }})
                </p>
            </header>

            {{-- Summary KPIs --}}
            <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @if ($report['scope'] === 'company')
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Health Score</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['health_score'] }}%</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Teams</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['total_teams'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Projects</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['total_projects'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Inactive Alerts</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['inactive_alerts'] }}</p>
                    </div>
                @elseif ($report['scope'] === 'team')
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Health Score</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['health_score'] }}%</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Active Members</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['active_members'] }} / {{ $report['kpis']['total_members'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Inactive Alerts</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['inactive_alerts'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Active Projects</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['active_projects'] }}</p>
                    </div>
                @else
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Tasks This Week</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['tasks_this_week'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Done / Left</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['tasks_done'] }} / {{ $report['kpis']['tasks_remaining'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Overdue Tasks</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['tasks_overdue'] }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-[11px] font-semibold uppercase text-slate-500">Workload</p>
                        <p class="mt-1 text-xl font-bold">{{ $report['kpis']['workload_level'] }}</p>
                    </div>
                @endif
            </section>

            {{-- Team or Member Tables --}}
            @if ($report['scope'] === 'team')
                <section>
                    <h2 class="mb-2 text-sm font-bold uppercase tracking-wider text-slate-700">Member Activity &amp; Workload</h2>
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-300 text-slate-600">
                                <th class="py-2 pr-3">Name</th>
                                <th class="py-2 pr-3">Role</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Workload</th>
                                <th class="py-2 pr-3">Active / Done / Overdue</th>
                                <th class="py-2">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['member_rows'] as $row)
                                <tr>
                                    <td class="py-2 pr-3 font-semibold">{{ $row['user']->name }}</td>
                                    <td class="py-2 pr-3">{{ $row['role'] }}</td>
                                    <td class="py-2 pr-3">{{ ucfirst(str_replace('_', ' ', $row['health_status'])) }}</td>
                                    <td class="py-2 pr-3">{{ $row['workload_level'] }}</td>
                                    <td class="py-2 pr-3">{{ $row['active_projects'] }} / {{ $row['completed_projects'] }} / {{ $row['overdue_projects'] }}</td>
                                    <td class="py-2">{{ $row['health_reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @elseif ($report['scope'] === 'company')
                <section>
                    <h2 class="mb-2 text-sm font-bold uppercase tracking-wider text-slate-700">Team-by-Team Summary</h2>
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-300 text-slate-600">
                                <th class="py-2 pr-3">Team</th>
                                <th class="py-2 pr-3">Health</th>
                                <th class="py-2 pr-3">Members</th>
                                <th class="py-2 pr-3">Alerts</th>
                                <th class="py-2">Active / Done / Overdue</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['team_summaries'] as $summary)
                                <tr>
                                    <td class="py-2 pr-3 font-semibold">{{ $summary['team']->name }}</td>
                                    <td class="py-2 pr-3">{{ $summary['health_score'] }}% ({{ $summary['health_label'] }})</td>
                                    <td class="py-2 pr-3">{{ $summary['active_members'] }} / {{ $summary['members_count'] }}</td>
                                    <td class="py-2 pr-3">{{ $summary['inactive_alerts'] }}</td>
                                    <td class="py-2">{{ $summary['active_projects'] }} / {{ $summary['completed_projects'] }} / {{ $summary['overdue_projects'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif

            {{-- Projects Table --}}
            <section>
                <h2 class="mb-2 text-sm font-bold uppercase tracking-wider text-slate-700">Project Health</h2>
                @if ($report['project_rows']->isEmpty())
                    <p class="text-xs text-slate-500">No projects to report.</p>
                @else
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-300 text-slate-600">
                                <th class="py-2 pr-3">Project</th>
                                @if ($report['scope'] === 'company')
                                    <th class="py-2 pr-3">Team</th>
                                @endif
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Health</th>
                                <th class="py-2">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['project_rows'] as $row)
                                <tr>
                                    <td class="py-2 pr-3 font-semibold">{{ $row['project']->name }}</td>
                                    @if ($report['scope'] === 'company')
                                        <td class="py-2 pr-3">{{ $row['team']->name }}</td>
                                    @endif
                                    <td class="py-2 pr-3">{{ $row['project']->statusLabel() }}</td>
                                    <td class="py-2 pr-3">{{ $row['health'] }}</td>
                                    <td class="py-2">{{ $row['project']->deadline?->format('Y-m-d') ?? 'No deadline' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            {{-- Trend Summary --}}
            <section class="border-t border-slate-200 pt-4">
                <h2 class="mb-1 text-sm font-bold uppercase tracking-wider text-slate-700">8-Week Productivity Summary</h2>
                <p class="text-xs text-slate-600">{{ $report['trend_comparison']['summary'] }}</p>
            </section>
        </article>
    </div>
</body>
</html>
