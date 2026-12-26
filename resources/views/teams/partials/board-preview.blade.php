@php
    $isManager = auth()->user()?->isManager() ?? false;
    $tasks = $projectTasks ?? collect();
    $assignees = $assignableMembers ?? collect();
    $columns = [
        \App\Models\Task::STATUS_TODO => ['label' => 'To Do', 'header' => 'text-slate-900', 'empty' => 'No tasks queued yet.'],
        \App\Models\Task::STATUS_DOING => ['label' => 'Doing', 'header' => 'text-amber-800', 'empty' => 'Nothing in progress right now.'],
        \App\Models\Task::STATUS_DONE => ['label' => 'Done', 'header' => 'text-emerald-800', 'empty' => 'Completed tasks will appear here.'],
    ];
@endphp

@if ($errors->has('title') || $errors->has('due_date') || $errors->has('assigned_to') || $errors->has('priority'))
    <div class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-700">
        {{ $errors->first() }}
    </div>
@endif

{{-- Manager Add Task Form (collapsible) --}}
@if ($isManager && isset($currentTeam, $currentProject) && $currentTeam && $currentProject)
    <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3.5" @if ($errors->has('title') || $errors->has('due_date') || $errors->has('assigned_to')) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-bold text-slate-800">
            <span>+ Add Task to {{ $currentProject->name }}</span>
            <span class="text-slate-400">Assign &amp; set deadline</span>
        </summary>

        <form method="POST" action="{{ route('teams.projects.tasks.store', ['team' => $currentTeam, 'project' => $currentProject]) }}" class="mt-3 space-y-3 border-t border-slate-200 pt-3">
            @csrf
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <input
                    name="title"
                    type="text"
                    required
                    maxlength="160"
                    value="{{ old('title') }}"
                    placeholder="Task title (e.g., Build login form)"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 sm:col-span-2"
                >

                <select
                    name="assigned_to"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                    <option value="">Unassigned</option>
                    @foreach ($assignees as $person)
                        <option value="{{ $person->id }}" @selected((int) old('assigned_to') === (int) $person->id)>
                            Assign to: {{ $person->name }}
                        </option>
                    @endforeach
                </select>

                <div class="grid grid-cols-2 gap-2">
                    <select
                        name="priority"
                        class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                    >
                        @foreach (\App\Models\Task::PRIORITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('priority', 'medium') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <input
                        name="due_date"
                        type="date"
                        value="{{ old('due_date') }}"
                        aria-label="Due date"
                        class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                    >
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    type="submit"
                    class="rounded-lg bg-teal-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                >
                    Add Task
                </button>
            </div>
        </form>
    </details>
@endif

{{-- Live 3-Column To Do / Doing / Done Kanban Board --}}
<div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-3">
    @foreach ($columns as $statusKey => $meta)
        @php
            $colTasks = $tasks->where('status', $statusKey);
        @endphp
        <div class="flex flex-col rounded-xl border border-slate-200 bg-slate-50 p-3.5">
            <div class="mb-3 flex items-center justify-between">
                <h4 class="text-sm font-bold {{ $meta['header'] }}">{{ $meta['label'] }}</h4>
                <span class="rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                    {{ $colTasks->count() }}
                </span>
            </div>

            <div class="flex-1 space-y-2.5">
                @forelse ($colTasks as $task)
                    @php
                        $isMine = (int) $task->assigned_to === (int) auth()->id();
                        $overdue = $task->isOverdue();
                    @endphp
                    <article class="rounded-lg border {{ $overdue ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 shadow-xs">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-xs font-bold leading-snug text-slate-900">{{ $task->title }}</p>
                            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $task->priorityBadgeClasses() }}">
                                {{ $task->priorityLabel() }}
                            </span>
                        </div>

                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                            @if ($task->assignee)
                                <span class="rounded-full px-2 py-0.5 font-medium {{ $isMine ? 'bg-teal-100 text-teal-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $isMine ? 'You' : $task->assignee->name }}
                                </span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-400">Unassigned</span>
                            @endif

                            @if ($task->due_date)
                                <span class="rounded-full px-2 py-0.5 font-semibold {{ $overdue ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $overdue ? 'Overdue · ' : 'Due ' }}{{ $task->due_date->format('M j') }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-2.5 flex flex-wrap items-center justify-between gap-1.5 border-t border-slate-100 pt-2">
                            <div class="flex flex-wrap items-center gap-1">
                                @foreach (\App\Models\Task::STATUSES as $targetStatus => $targetLabel)
                                    @if ($targetStatus !== $task->status)
                                        <form method="POST" action="{{ route('teams.projects.tasks.status', ['team' => $currentTeam, 'project' => $currentProject, 'task' => $task]) }}">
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

                            @if ($isManager)
                                <form
                                    method="POST"
                                    action="{{ route('teams.projects.tasks.destroy', ['team' => $currentTeam, 'project' => $currentProject, 'task' => $task]) }}"
                                    onsubmit="return confirm('Delete this task?');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="text-[10px] font-semibold text-rose-500 transition hover:text-rose-700 cursor-pointer"
                                    >
                                        Delete
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="flex min-h-[100px] items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white px-3 py-5 text-center text-xs text-slate-400">
                        {{ $meta['empty'] }}
                    </div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
