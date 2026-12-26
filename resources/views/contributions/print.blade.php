<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contribution Report — {{ $team->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-900 antialiased print:bg-white">
    @php
        $kpis = $report['kpis'];
        $formula = $report['formula'];
        $selectedProject = $report['selected_project'];
    @endphp

    <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 print:max-w-none print:p-0">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a
                href="{{ $backUrl }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Contributions</span>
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
                <p class="text-xs font-semibold uppercase tracking-wider text-teal-700">Scrum &middot; Contribution Report</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">
                    {{ $team->name }}{{ $selectedProject ? ' — ' . $selectedProject->name : ' — All Projects' }}
                </h1>
                <p class="mt-1 text-xs text-slate-500">
                    Generated {{ $report['generated_at']->format('F j, Y g:i A') }}
                    &middot; Prepared for {{ $user->name }} ({{ $user->roleLabel() }})
                </p>
            </header>

            {{-- Summary KPIs --}}
            <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-[11px] font-semibold uppercase text-slate-500">Overall Progress</p>
                    <p class="mt-1 text-xl font-bold">{{ $kpis['overall_progress_percent'] }}%</p>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-[11px] font-semibold uppercase text-slate-500">Tasks Done / Total</p>
                    <p class="mt-1 text-xl font-bold">{{ $kpis['done_tasks'] }} / {{ $kpis['total_tasks'] }}</p>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-[11px] font-semibold uppercase text-slate-500">Active Contributors</p>
                    <p class="mt-1 text-xl font-bold">{{ $kpis['active_contributors'] }} / {{ $kpis['total_members'] }}</p>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-[11px] font-semibold uppercase text-slate-500">Total Points</p>
                    <p class="mt-1 text-xl font-bold">{{ $kpis['total_points'] }}</p>
                </div>
            </section>

            {{-- Project Progress Table --}}
            <section>
                <h2 class="mb-2 text-sm font-bold uppercase tracking-wider text-slate-700">Project Progress</h2>
                @if ($report['project_progress']->isEmpty())
                    <p class="text-xs text-slate-500">No projects to report.</p>
                @else
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-300 text-slate-600">
                                <th class="py-2 pr-3">Project</th>
                                <th class="py-2 pr-3">Progress</th>
                                <th class="py-2 pr-3">Done</th>
                                <th class="py-2 pr-3">Doing</th>
                                <th class="py-2 pr-3">To Do</th>
                                <th class="py-2">Deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['project_progress'] as $row)
                                <tr>
                                    <td class="py-2 pr-3 font-semibold">{{ $row['project']->name }}</td>
                                    <td class="py-2 pr-3 font-semibold">{{ $row['progress_percent'] }}%</td>
                                    <td class="py-2 pr-3">{{ $row['done_tasks'] }}</td>
                                    <td class="py-2 pr-3">{{ $row['doing_tasks'] }}</td>
                                    <td class="py-2 pr-3">{{ $row['todo_tasks'] }}</td>
                                    <td class="py-2">{{ $row['project']->deadline?->format('Y-m-d') ?? 'No deadline' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            {{-- Member Contribution Table --}}
            <section>
                <h2 class="mb-2 text-sm font-bold uppercase tracking-wider text-slate-700">Member Contribution Scores &amp; Tasks</h2>
                <table class="w-full border-collapse text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-300 text-slate-600">
                            <th class="py-2 pr-3">Member</th>
                            <th class="py-2 pr-3">Role</th>
                            <th class="py-2 pr-3">Score</th>
                            <th class="py-2 pr-3">Share</th>
                            <th class="py-2 pr-3">Completed Tasks</th>
                            <th class="py-2">Remaining Tasks</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach ($report['member_scores'] as $row)
                            <tr class="align-top">
                                <td class="py-2 pr-3 font-semibold">{{ $row['user']->name }}</td>
                                <td class="py-2 pr-3">{{ $row['role'] }}</td>
                                <td class="py-2 pr-3">{{ $row['score_points'] }} pts</td>
                                <td class="py-2 pr-3 font-semibold">{{ $row['contribution_percent'] }}%</td>
                                <td class="py-2 pr-3">
                                    {{ $row['completed_tasks']->isEmpty() ? 'None (' . $row['tasks_done'] . ')' : $row['completed_tasks']->pluck('title')->implode(', ') }}
                                </td>
                                <td class="py-2">
                                    {{ $row['remaining_tasks']->isEmpty() ? 'None (' . $row['tasks_remaining'] . ')' : $row['remaining_tasks']->pluck('title')->implode(', ') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <footer class="border-t border-slate-200 pt-3 text-[11px] text-slate-500">
                Scoring formula: High={{ $formula['high'] }} pts, Medium={{ $formula['medium'] }} pts, Low={{ $formula['low'] }} pts, On-time bonus=+{{ $formula['on_time_bonus'] }} pt, Doing={{ $formula['doing'] }} pt{{ ! $selectedProject ? ', Team chat msg=' . $formula['message'] . ' pt (cap ' . $formula['message_cap'] . ' pts, DMs excluded)' : '' }}.
            </footer>
        </article>
    </div>
</body>
</html>
