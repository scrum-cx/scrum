@extends('layouts.app')

@section('title', 'Join a Team')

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
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Join a team</h1>
            <p class="mt-1.5 text-sm text-slate-500">
                Paste the invite link (or invite code) shared by your manager to join their team workspace.
            </p>

            @if ($errors->has('invite_link'))
                <div class="mt-5 rounded-lg border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">
                    {{ $errors->first('invite_link') }}
                </div>
            @endif

            <form method="POST" action="{{ route('teams.join.submit') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="invite_link" class="mb-1.5 block text-sm font-semibold text-slate-700">Invite link</label>
                    <input
                        id="invite_link"
                        name="invite_link"
                        type="text"
                        value="{{ old('invite_link') }}"
                        required
                        autofocus
                        placeholder="http://127.0.0.1:8000/invites/..."
                        class="w-full rounded-lg border px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('invite_link') ? 'border-rose-400 bg-rose-50/40 focus:border-rose-500 focus:ring-rose-500/20' : 'border-slate-300 focus:border-teal-600 focus:ring-teal-600/20' }}"
                    >
                    @error('invite_link')
                        <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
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
                        Join Team
                    </button>
                </div>
            </form>
        </section>
    </div>
@endsection
