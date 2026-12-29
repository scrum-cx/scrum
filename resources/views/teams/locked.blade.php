@extends('layouts.app')

@section('title', 'Team Locked — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-xl space-y-6">
        <a
            href="{{ $unlockedTeam ? route('teams.show', $unlockedTeam) : route('teams.index') }}"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
        >
            <span aria-hidden="true">&larr;</span>
            <span>{{ $unlockedTeam ? 'Back to ' . $unlockedTeam->name : 'Back to Teams' }}</span>
        </a>

        <section class="rounded-2xl border border-amber-200 bg-white p-8 text-center shadow-sm">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-100 text-amber-700">
                <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
            </div>

            <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                Team Locked
            </span>

            <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900">{{ $team->name }}</h1>

            @if ($isOwner)
                <p class="mx-auto mt-2 max-w-md text-sm text-slate-600">
                    Your Free tier keeps your first created team operational. All data in <strong>{{ $team->name }}</strong> is saved and will unlock automatically when you re-subscribe to <strong>Plus</strong>.
                </p>

                <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                    <a
                        href="{{ route('profile.edit') }}#billing"
                        class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500"
                    >
                        Re-subscribe to Plus
                    </a>
                    @if ($unlockedTeam)
                        <a
                            href="{{ route('teams.show', $unlockedTeam) }}"
                            class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Open {{ $unlockedTeam->name }}
                        </a>
                    @endif
                </div>
            @else
                <p class="mx-auto mt-2 max-w-md text-sm text-slate-600">
                    This team is currently locked because its manager is on the Free tier. All projects, tasks, and files are preserved and will reopen once the manager re-subscribes to Plus.
                </p>

                @if ($unlockedTeam)
                    <div class="mt-6">
                        <a
                            href="{{ route('teams.show', $unlockedTeam) }}"
                            class="inline-flex rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                        >
                            Switch to {{ $unlockedTeam->name }}
                        </a>
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
