@extends('layouts.app')

@section('title', 'Create Project — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <a
            href="{{ route('teams.show', $team) }}"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
        >
            <span aria-hidden="true">&larr;</span>
            <span>Back to Team</span>
        </a>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="mb-6">
                <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                    {{ $team->name }}
                </span>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Create a new project</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Add another project under <strong>{{ $team->name }}</strong> to manage multiple workstreams simultaneously.
                </p>
            </div>

            @if ($errors->any())
                <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    <ul class="list-disc space-y-1 pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('teams.projects.store', $team) }}" class="space-y-5">
                @csrf

                <div>
                    <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Project name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name') }}"
                        required
                        maxlength="120"
                        autofocus
                        placeholder="e.g., Mobile App Redesign"
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                </div>

                <div>
                    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Description <span class="font-normal text-slate-400">(optional)</span>
                    </label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        maxlength="2000"
                        placeholder="Brief summary of this project's goal..."
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >{{ old('description') }}</textarea>
                </div>

                <div>
                    <label for="deadline" class="mb-1.5 block text-sm font-semibold text-slate-700">
                        Target deadline <span class="font-normal text-slate-400">(optional)</span>
                    </label>
                    <input
                        id="deadline"
                        name="deadline"
                        type="date"
                        value="{{ old('deadline') }}"
                        class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                    >
                </div>

                {{-- Project Members Assignment --}}
                <div>
                    <span class="mb-2 block text-sm font-semibold text-slate-700">Project members</span>
                    <p class="mb-3 text-xs text-slate-500">
                        Selected team members will see this project under &ldquo;View Other Projects&rdquo;.
                    </p>
                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-slate-50/70">
                        <input type="hidden" name="member_ids[]" value="{{ $team->created_by }}">
                        @foreach ($memberships as $membership)
                            @php
                                $memberUser = $membership->user;
                                $isOwner = (int) $memberUser->id === (int) $team->created_by;
                                $oldIds = old('member_ids');
                                $checked = $isOwner || ($oldIds === null) || in_array($memberUser->id, (array) $oldIds);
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
                    <a
                        href="{{ route('teams.show', $team) }}"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancel
                    </a>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800 cursor-pointer"
                    >
                        Create Project
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
