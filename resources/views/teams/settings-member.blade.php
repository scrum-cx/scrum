@extends('layouts.app')

@section('title', 'Team Settings — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <a
            href="{{ route('teams.show', $team) }}"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
        >
            <span aria-hidden="true">&larr;</span>
            <span>Back to Team</span>
        </a>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Team Settings</h1>
            <p class="mt-1 text-sm text-slate-500">Settings for &ldquo;{{ $team->name }}&rdquo;</p>

            <dl class="mt-5 grid grid-cols-1 gap-4 rounded-xl border border-slate-100 bg-slate-50 p-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Team Name</dt>
                    <dd class="mt-0.5 text-sm font-bold text-slate-900">{{ $team->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Your Role</dt>
                    <dd class="mt-0.5">
                        <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-700">
                            {{ $membership?->role ?? 'Member' }}
                        </span>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-rose-900">Leave Team</h2>
                    <p class="mt-1 text-xs text-rose-700">
                        You will lose access to &ldquo;{{ $team->name }}&rdquo; until you rejoin with a valid invite link.
                    </p>
                </div>
                <form
                    method="POST"
                    action="{{ route('teams.leave', $team) }}"
                    onsubmit="return confirm('Are you sure you want to leave {{ addslashes($team->name) }}?');"
                >
                    @csrf
                    <button
                        type="submit"
                        class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-500 cursor-pointer"
                    >
                        Leave Team
                    </button>
                </form>
            </div>
        </section>
    </div>
@endsection
