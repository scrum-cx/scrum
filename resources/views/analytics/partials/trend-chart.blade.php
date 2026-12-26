@php
    $maxValue = max(1, (int) collect($trend)->max('total_activity'));
    $direction = $comparison['direction'] ?? 'flat';
    $directionBadge = match ($direction) {
        'up' => 'bg-emerald-100 text-emerald-700',
        'down' => 'bg-rose-100 text-rose-700',
        default => 'bg-slate-100 text-slate-600',
    };
    $directionLabel = match ($direction) {
        'up' => '↑ Increasing',
        'down' => '↓ Decreasing',
        default => '→ Steady',
    };
@endphp

<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
        <div>
            <h2 class="text-lg font-bold text-slate-900">{{ $title ?? '8-Week Productivity Trend' }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $comparison['summary'] ?? '' }}</p>
        </div>
        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $directionBadge }}">
            {{ $directionLabel }}
            @if ($comparison['percent'] !== null)
                ({{ $comparison['percent'] > 0 ? '+' : '' }}{{ $comparison['percent'] }}%)
            @endif
        </span>
    </div>

    <div class="mt-6">
        <div class="grid grid-cols-8 items-end gap-2 sm:gap-4 h-44 border-b border-slate-200 px-1 pb-1">
            @foreach ($trend as $bucket)
                @php
                    $tasksH = (int) round((($bucket['tasks_completed'] ?? 0) / $maxValue) * 100);
                    $createdH = (int) round(($bucket['projects_created'] / $maxValue) * 100);
                    $completedH = (int) round(($bucket['projects_completed'] / $maxValue) * 100);
                    $joinedH = (int) round(($bucket['members_joined'] / $maxValue) * 100);
                @endphp
                <div
                    class="flex h-full flex-col items-center justify-end"
                    title="{{ $bucket['label'] }}: {{ $bucket['tasks_completed'] ?? 0 }} tasks done, {{ $bucket['projects_created'] }} projects created, {{ $bucket['projects_completed'] }} completed, {{ $bucket['members_joined'] }} joined"
                >
                    <span class="mb-1 text-[11px] font-semibold text-slate-500">
                        {{ $bucket['total_activity'] > 0 ? $bucket['total_activity'] : '' }}
                    </span>
                    <div class="flex w-full max-w-[44px] flex-1 flex-col justify-end overflow-hidden rounded-t-md bg-slate-100">
                        @if ($bucket['total_activity'] === 0)
                            <div class="h-[2px] w-full bg-slate-200"></div>
                        @else
                            @if (($bucket['tasks_completed'] ?? 0) > 0)
                                <div class="w-full bg-sky-500 transition-all" style="height: {{ max(6, $tasksH) }}%"></div>
                            @endif
                            @if ($bucket['members_joined'] > 0)
                                <div class="w-full bg-indigo-400 transition-all" style="height: {{ max(6, $joinedH) }}%"></div>
                            @endif
                            @if ($bucket['projects_completed'] > 0)
                                <div class="w-full bg-emerald-500 transition-all" style="height: {{ max(6, $completedH) }}%"></div>
                            @endif
                            @if ($bucket['projects_created'] > 0)
                                <div class="w-full bg-teal-600 transition-all" style="height: {{ max(6, $createdH) }}%"></div>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-2 grid grid-cols-8 gap-2 sm:gap-4 px-1 text-center">
            @foreach ($trend as $bucket)
                <span class="text-[11px] font-medium text-slate-500">{{ $bucket['label'] }}</span>
            @endforeach
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-600">
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-xs bg-sky-500"></span>
                <span>Tasks Completed</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-xs bg-teal-600"></span>
                <span>Projects Created</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-xs bg-emerald-500"></span>
                <span>Projects Completed</span>
            </span>
            @if ($showJoined ?? true)
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-xs bg-indigo-400"></span>
                    <span>Members Joined</span>
                </span>
            @endif
        </div>
    </div>
</section>
