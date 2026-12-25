@extends('layouts.app')

@section('title', 'Team Members — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            @if ($isOwner)
                <a
                    href="{{ route('teams.settings', $team) }}"
                    class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    Team Settings &amp; Invite Link
                </a>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3.5 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-sm font-medium text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-6 flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Team Members</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $team->name }} &middot; {{ $memberships->count() }} {{ Str::plural('member', $memberships->count()) }}
                    </p>
                </div>

                @if ($isOwner)
                    <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                        Type any custom role to assign it
                    </span>
                @endif
            </div>

            <datalist id="suggested-team-roles">
                <option value="Manager"></option>
                <option value="Employee"></option>
                <option value="Student"></option>
                <option value="Teacher"></option>
                <option value="Team Lead"></option>
                <option value="Developer"></option>
                <option value="Designer"></option>
                <option value="QA Engineer"></option>
            </datalist>

            <div class="divide-y divide-slate-100">
                @foreach ($memberships as $membership)
                    @php
                        $memberUser = $membership->user;
                        $isTeamOwner = (int) $memberUser->id === (int) $team->created_by;
                    @endphp
                    <div class="flex flex-col gap-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                        {{-- Photo + Name + Role --}}
                        <div class="flex items-center gap-3.5 min-w-0">
                            @if ($memberUser->avatarUrl())
                                <img
                                    src="{{ $memberUser->avatarUrl() }}"
                                    alt="{{ $memberUser->name }}"
                                    class="h-11 w-11 shrink-0 rounded-full object-cover border border-slate-200"
                                >
                            @else
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white {{ $isTeamOwner ? 'bg-indigo-600' : 'bg-teal-600' }}">
                                    {{ $memberUser->initials() }}
                                </span>
                            @endif

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="truncate text-sm font-bold text-slate-900">{{ $memberUser->name }}</p>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $isTeamOwner ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                                        {{ $membership->role }}
                                    </span>
                                    @if ($isTeamOwner)
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-600">
                                            Owner
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-0.5 truncate text-xs text-slate-500">{{ $memberUser->email }}</p>
                            </div>
                        </div>

                        {{-- Manager Inline Role Assignment --}}
                        @if ($isOwner)
                            <form
                                method="POST"
                                action="{{ route('teams.members.role', ['team' => $team, 'member' => $membership]) }}"
                                class="flex items-center gap-2 shrink-0"
                            >
                                @csrf
                                @method('PATCH')
                                <label for="role-{{ $membership->id }}" class="sr-only">Role for {{ $memberUser->name }}</label>
                                <input
                                    id="role-{{ $membership->id }}"
                                    name="role"
                                    type="text"
                                    list="suggested-team-roles"
                                    value="{{ old('role', $membership->role) }}"
                                    required
                                    maxlength="60"
                                    placeholder="e.g., Employee"
                                    class="w-40 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                                >
                                <button
                                    type="submit"
                                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
                                >
                                    Save
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>
@endsection
