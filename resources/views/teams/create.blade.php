@extends('layouts.app')

@section('title', 'Create New Team')

@section('content')
    <div class="mx-auto max-w-xl space-y-6">
        <a
            href="{{ $backTeam ? route('teams.show', $backTeam) : route('teams.index') }}"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
        >
            <span aria-hidden="true">&larr;</span>
            <span>Back to Team</span>
        </a>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Create a new team</h1>
                    <p class="mt-1.5 text-sm text-slate-500">
                        Give your team a name. After creating it, you&rsquo;ll receive a shareable invite link so members can join.
                    </p>
                </div>

                <span class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ $user->isPlus() ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-700' }}">
                    @if ($user->isPlus())
                        Plus: Unlimited teams
                    @else
                        Free: {{ $ownedTeamsCount }} / {{ \App\Models\User::FREE_TEAM_LIMIT }} team
                    @endif
                </span>
            </div>

            @if ($errors->any())
                <div class="mt-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    {{ $errors->first() }}
                </div>
            @endif

            @if ($canCreateTeam)
                <form method="POST" action="{{ route('teams.store') }}" class="mt-6 space-y-5">
                    @csrf

                    <div>
                        <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Team name</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name') }}"
                            required
                            maxlength="120"
                            autofocus
                            placeholder="e.g., CSE470 Group 7"
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <a
                            href="{{ $backTeam ? route('teams.show', $backTeam) : route('teams.index') }}"
                            class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Cancel
                        </a>
                        <button
                            type="submit"
                            class="rounded-lg bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500 cursor-pointer"
                        >
                            Create Team &amp; Get Invite Link
                        </button>
                    </div>
                </form>
            @else
                <div class="mt-6 rounded-xl border border-indigo-200 bg-indigo-50/70 p-5 space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-indigo-950">Upgrade to Plus to create another team</h2>
                        <p class="mt-1 text-sm text-indigo-900">
                            Your Free tier allows only <strong>1 team</strong> ({{ $ownedTeamsCount }} already created). Subscribe to the <strong>Plus</strong> tier in Profile Settings to unlock unlimited teams.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <a
                            href="{{ route('profile.edit') }}#billing"
                            class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500"
                        >
                            Go to Plus Subscription &rarr;
                        </a>
                        <a
                            href="{{ $backTeam ? route('teams.show', $backTeam) : route('teams.index') }}"
                            class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Back
                        </a>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endsection
