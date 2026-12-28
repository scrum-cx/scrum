@extends('layouts.app')

@section('title', 'Support — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            <span class="rounded-full {{ $isOwner ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }} px-3 py-1 text-xs font-semibold">
                {{ $team->name }} &middot; {{ $isOwner ? 'Manager Support Queue' : 'My Support Requests' }}
            </span>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-5 py-3 text-sm text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Member Create Request Form --}}
        @if (! $isOwner)
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Support Requests</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Report technical issues, access problems, task questions, or schedule concerns directly to your manager. You can track whether each request is solved below.
                </p>

                <form method="POST" action="{{ route('teams.support.store', $team) }}" class="mt-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label for="support-subject" class="mb-1.5 block text-xs font-semibold text-slate-700">Subject</label>
                            <input
                                id="support-subject"
                                name="subject"
                                type="text"
                                required
                                maxlength="160"
                                value="{{ old('subject') }}"
                                placeholder="e.g., Cannot access project files"
                                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                            >
                        </div>

                        <div>
                            <label for="support-category" class="mb-1.5 block text-xs font-semibold text-slate-700">Issue Type</label>
                            <select
                                id="support-category"
                                name="category"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none"
                            >
                                @foreach (\App\Models\SupportRequest::CATEGORIES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('category', 'general') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="support-description" class="mb-1.5 block text-xs font-semibold text-slate-700">Details</label>
                        <textarea
                            id="support-description"
                            name="description"
                            rows="3"
                            required
                            maxlength="3000"
                            placeholder="Describe the issue and what help you need..."
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >{{ old('description') }}</textarea>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="rounded-lg bg-teal-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                        >
                            Send Support Request
                        </button>
                    </div>
                </form>
            </section>
        @else
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Team Support Requests</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Review issues reported by members in {{ $team->name }} and mark resolved requests as solved.
                </p>
            </section>
        @endif

        {{-- Requests List --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">
                    {{ $isOwner ? 'Submitted Requests' : 'My Requests' }} ({{ $openCount + $solvedCount }})
                </h2>

                <nav class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1" aria-label="Filter support requests">
                    <a
                        href="{{ route('teams.support.index', ['team' => $team, 'status' => 'all']) }}"
                        class="rounded-md px-3 py-1 text-xs font-semibold {{ ! in_array($filter, ['open', 'solved'], true) ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        All ({{ $openCount + $solvedCount }})
                    </a>
                    <a
                        href="{{ route('teams.support.index', ['team' => $team, 'status' => 'open']) }}"
                        class="rounded-md px-3 py-1 text-xs font-semibold {{ $filter === 'open' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Unsolved ({{ $openCount }})
                    </a>
                    <a
                        href="{{ route('teams.support.index', ['team' => $team, 'status' => 'solved']) }}"
                        class="rounded-md px-3 py-1 text-xs font-semibold {{ $filter === 'solved' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Solved ({{ $solvedCount }})
                    </a>
                </nav>
            </div>

            @if ($requests->isEmpty())
                <div class="flex min-h-[140px] flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                    <p class="text-sm font-semibold text-slate-600">No support requests found</p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $isOwner ? 'Member issue requests will appear here.' : 'Use the form above whenever you need help from your manager.' }}
                    </p>
                </div>
            @else
                <div class="space-y-4">
                    @foreach ($requests as $item)
                        <article class="rounded-xl border {{ $item->isSolved() ? 'border-emerald-200 bg-emerald-50/30' : 'border-slate-200 bg-white' }} p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $item->statusBadgeClasses() }}">
                                            {{ $item->statusLabel() }}
                                        </span>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                                            {{ $item->categoryLabel() }}
                                        </span>
                                    </div>
                                    <h3 class="mt-2 text-base font-bold text-slate-900">{{ $item->subject }}</h3>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        @if ($isOwner)
                                            Submitted by <strong class="text-slate-700">{{ $item->user?->name }}</strong> &middot;
                                        @endif
                                        {{ $item->created_at?->format('M j, Y · g:i A') }}
                                    </p>
                                </div>

                                @if ((int) $item->user_id === (int) $user->id || $isOwner)
                                    <form method="POST" action="{{ route('teams.support.destroy', ['team' => $team, 'supportRequest' => $item]) }}" onsubmit="return confirm('Delete this support request?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-500 hover:text-rose-700 cursor-pointer">
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </div>

                            <p class="mt-3 whitespace-pre-wrap text-sm leading-relaxed text-slate-700">{{ $item->description }}</p>

                            @if ($item->isSolved())
                                <div class="mt-3 rounded-lg border border-emerald-200 bg-white px-3.5 py-2.5 text-xs text-emerald-900">
                                    <p class="font-semibold">
                                        Solved by {{ $item->resolver?->name ?? 'Manager' }}
                                        @if ($item->resolved_at)
                                            on {{ $item->resolved_at->format('M j, Y · g:i A') }}
                                        @endif
                                    </p>
                                    @if ($item->manager_note)
                                        <p class="mt-1 text-slate-700">{{ $item->manager_note }}</p>
                                    @endif
                                </div>
                            @endif

                            {{-- Manager Actions --}}
                            @if ($isOwner)
                                <div class="mt-4 border-t border-slate-100 pt-3">
                                    @if (! $item->isSolved())
                                        <form method="POST" action="{{ route('teams.support.solve', ['team' => $team, 'supportRequest' => $item]) }}" class="flex flex-col gap-2 sm:flex-row">
                                            @csrf
                                            @method('PATCH')
                                            <input
                                                type="text"
                                                name="manager_note"
                                                maxlength="1000"
                                                placeholder="Optional resolution note for the member..."
                                                class="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                                            >
                                            <button
                                                type="submit"
                                                class="shrink-0 rounded-lg bg-emerald-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-500 cursor-pointer"
                                            >
                                                Mark as Solved
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('teams.support.reopen', ['team' => $team, 'supportRequest' => $item]) }}" class="flex justify-end">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="submit"
                                                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                            >
                                                Reopen Request
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
