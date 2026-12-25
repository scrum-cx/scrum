@extends('layouts.app')

@section('title', 'Project Settings — ' . $project->name)

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <a
            href="{{ route('teams.show', ['team' => $team, 'project' => $project->id]) }}"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
        >
            <span aria-hidden="true">&larr;</span>
            <span>Back to Team</span>
        </a>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3.5 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-sm text-rose-700">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Project Settings</h1>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $project->statusBadgeClasses() }}">
                    {{ $project->statusLabel() }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                Manage &ldquo;{{ $project->name }}&rdquo; under <strong>{{ $team->name }}</strong>.
            </p>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <form method="POST" action="{{ route('teams.projects.update', ['team' => $team, 'project' => $project]) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div>
                    <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Project name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name', $project->name) }}"
                        required
                        maxlength="120"
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                </div>

                <div>
                    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">Description</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        maxlength="2000"
                        placeholder="Brief summary of this project's goal..."
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >{{ old('description', $project->description) }}</textarea>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="status" class="mb-1.5 block text-sm font-semibold text-slate-700">Status</label>
                        <select
                            id="status"
                            name="status"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                            @foreach (\App\Models\Project::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $project->status) === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="deadline" class="mb-1.5 block text-sm font-semibold text-slate-700">Target deadline</label>
                        <input
                            id="deadline"
                            name="deadline"
                            type="date"
                            value="{{ old('deadline', $project->deadline?->format('Y-m-d')) }}"
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                    </div>
                </div>

                {{-- Change Project Team --}}
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <label for="team_id" class="mb-1.5 block text-sm font-semibold text-slate-800">Change project team</label>
                    <p class="mb-3 text-xs text-slate-500">
                        Move this project to another team you manage. Existing members who are also in the destination team stay assigned automatically.
                    </p>
                    <select
                        id="team_id"
                        name="team_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                        @foreach ($managerTeams as $managerTeam)
                            <option value="{{ $managerTeam->id }}" @selected((int) old('team_id', $team->id) === (int) $managerTeam->id)>
                                {{ $managerTeam->name }}{{ (int) $managerTeam->id === (int) $team->id ? ' (Current)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Manage Assigned Members --}}
                <div>
                    <span class="mb-2 block text-sm font-semibold text-slate-700">Assigned team members</span>
                    <p class="mb-3 text-xs text-slate-500">
                        Unchecking a member hides this project from their &ldquo;View Other Projects&rdquo; list.
                    </p>
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-slate-50/70">
                        @foreach ($memberships as $membership)
                            @php
                                $memberUser = $membership->user;
                                $isOwner = (int) $memberUser->id === (int) $team->created_by;
                                $checked = $isOwner || in_array((int) $memberUser->id, old('member_ids', $assignedUserIds));
                            @endphp
                            <label class="flex items-center justify-between gap-3 px-4 py-3 {{ $isOwner ? 'opacity-80' : 'cursor-pointer hover:bg-white' }}">
                                <div class="flex items-center gap-3 min-w-0">
                                    <input
                                        type="checkbox"
                                        name="member_ids[]"
                                        value="{{ $memberUser->id }}"
                                        class="h-4 w-4 rounded border-slate-300 text-teal-600 focus:ring-teal-600"
                                        @checked($checked)
                                        @disabled($isOwner)
                                    >
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-slate-900">{{ $memberUser->name }}</p>
                                        <p class="truncate text-xs text-slate-500">{{ $memberUser->email }}</p>
                                    </div>
                                </div>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $isOwner ? 'bg-indigo-100 text-indigo-700' : 'bg-white text-slate-600 border border-slate-200' }}">
                                    {{ $membership->role }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800 cursor-pointer"
                    >
                        Save Changes
                    </button>
                </div>
            </form>
        </section>

        {{-- Danger Zone: Delete Project --}}
        <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-rose-900">Delete Project</h2>
                    <p class="mt-1 text-xs text-rose-700">
                        Permanently deletes &ldquo;{{ $project->name }}&rdquo; from {{ $team->name }}. This action cannot be undone.
                    </p>
                </div>
                <form
                    method="POST"
                    action="{{ route('teams.projects.destroy', ['team' => $team, 'project' => $project]) }}"
                    onsubmit="return confirm('Permanently delete project {{ addslashes($project->name) }}? This cannot be undone.');"
                >
                    @csrf
                    @method('DELETE')
                    <button
                        type="submit"
                        class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-500 cursor-pointer"
                    >
                        Delete Project
                    </button>
                </form>
            </div>
        </section>
    </div>
@endsection
