@extends('layouts.app')

@section('title', 'Team Settings — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <a
            href="{{ route('teams.show', $team) }}"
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
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-sm font-medium text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Team Settings</h1>
            <p class="mt-1 text-sm text-slate-500">Manage &ldquo;{{ $team->name }}&rdquo;, invite links, and team members.</p>
        </div>

        {{-- Rename Team --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Team Name</h2>
            <p class="mt-1 text-xs text-slate-500">Changes will appear for all team members.</p>

            <form method="POST" action="{{ route('teams.update', $team) }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                @csrf
                @method('PUT')
                <input
                    name="name"
                    type="text"
                    value="{{ old('name', $team->name) }}"
                    required
                    maxlength="120"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                >
                <button
                    type="submit"
                    class="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
                >
                    Save Name
                </button>
            </form>
        </section>

        {{-- Invite Link --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Invite Link</h2>
            <p class="mt-1 text-xs text-slate-500">Share this link with members so they can join {{ $team->name }}.</p>

            <div class="mt-4 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                <input
                    id="settings-invite-link"
                    type="text"
                    readonly
                    value="{{ $team->inviteUrl() }}"
                    class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2 text-xs font-mono text-slate-800 focus:outline-none"
                >
                <button
                    type="button"
                    data-copy-target="settings-invite-link"
                    class="shrink-0 rounded-lg bg-teal-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                >
                    Copy Link
                </button>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                <p class="text-xs text-slate-500">
                    Invite code: <span class="font-mono font-semibold text-slate-700">{{ $team->invite_code }}</span>
                </p>
                <form method="POST" action="{{ route('teams.invite.regenerate', $team) }}" onsubmit="return confirm('Generate a new invite link? The old link will stop working.');">
                    @csrf
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
                    >
                        Regenerate Link
                    </button>
                </form>
            </div>
        </section>

        {{-- Remove Members --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Members ({{ $memberships->count() }})</h2>
                    <p class="mt-1 text-xs text-slate-500">Remove members from this team if needed. Manage roles on the Team Members page.</p>
                </div>
                <a
                    href="{{ route('teams.members.index', $team) }}"
                    class="text-xs font-semibold text-teal-700 hover:text-teal-600"
                >
                    Assign Roles &rarr;
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @foreach ($memberships as $membership)
                    @php
                        $memberUser = $membership->user;
                        $isTeamOwner = (int) $memberUser->id === (int) $team->created_by;
                    @endphp
                    <div class="flex items-center justify-between gap-3 py-3">
                        <div class="flex items-center gap-3 min-w-0">
                            @if ($memberUser->avatarUrl())
                                <img
                                    src="{{ $memberUser->avatarUrl() }}"
                                    alt="{{ $memberUser->name }}"
                                    class="h-9 w-9 shrink-0 rounded-full object-cover border border-slate-200"
                                >
                            @else
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $isTeamOwner ? 'bg-indigo-600' : 'bg-teal-600' }}">
                                    {{ $memberUser->initials() }}
                                </span>
                            @endif
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-900">
                                    {{ $memberUser->name }}
                                    <span class="ml-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium {{ $isTeamOwner ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $membership->role }}
                                    </span>
                                </p>
                                <p class="truncate text-xs text-slate-500">{{ $memberUser->email }}</p>
                            </div>
                        </div>

                        @if ($isTeamOwner)
                            <span class="text-xs font-medium text-slate-400">Owner</span>
                        @else
                            <form
                                method="POST"
                                action="{{ route('teams.members.destroy', ['team' => $team, 'member' => $membership]) }}"
                                onsubmit="return confirm('Remove {{ addslashes($memberUser->name) }} from this team?');"
                            >
                                @csrf
                                @method('DELETE')
                                <button
                                    type="submit"
                                    class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                                >
                                    Remove
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Plus Plan Shortcut (Managed in Profile Settings) --}}
        <section class="rounded-2xl border border-indigo-200 bg-indigo-50/60 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-indigo-950">
                        {{ $user->isPlus() ? 'Plus Plan Active' : 'Need More Teams? Upgrade to Plus' }}
                    </h2>
                    <p class="mt-1 text-xs text-indigo-800">
                        @if ($user->isPlus())
                            You can create unlimited teams. Manage or cancel your subscription in Profile Settings.
                        @else
                            The Free tier allows 1 team. Subscribe to Plus in Profile Settings to create unlimited teams.
                        @endif
                    </p>
                </div>
                <a
                    href="{{ route('profile.edit') }}#billing"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500"
                >
                    {{ $user->isPlus() ? 'Manage Plan' : 'Go to Plus Plan' }}
                </a>
            </div>
        </section>

        {{-- Danger Zone: Delete Team --}}
        <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-rose-900">Delete Team</h2>
                    <p class="mt-1 text-xs text-rose-700">
                        Permanently deletes &ldquo;{{ $team->name }}&rdquo; and removes all memberships. This action cannot be undone.
                    </p>
                </div>
                <form
                    method="POST"
                    action="{{ route('teams.destroy', $team) }}"
                    onsubmit="return confirm('Permanently delete team {{ addslashes($team->name) }}? This cannot be undone.');"
                >
                    @csrf
                    @method('DELETE')
                    <button
                        type="submit"
                        class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-500 cursor-pointer"
                    >
                        Delete Team
                    </button>
                </form>
            </div>
        </section>
    </div>
@endsection
