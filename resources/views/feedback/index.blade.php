@extends('layouts.app')

@section('title', 'Feedbacks & Check-ins — ' . $team->name)

@section('content')
    <div class="mx-auto max-w-5xl space-y-6">
        {{-- Top Bar: Back + Tabs --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            <nav class="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-xs" aria-label="Feedback sections">
                <a
                    href="{{ route('teams.feedback.index', ['team' => $team, 'tab' => 'feedback']) }}"
                    class="rounded-md px-3.5 py-1.5 text-xs font-semibold transition {{ $activeTab === 'feedback' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                >
                    Peer Feedback &amp; Ratings
                </a>
                <a
                    href="{{ route('teams.feedback.index', ['team' => $team, 'tab' => 'checkins']) }}"
                    class="rounded-md px-3.5 py-1.5 text-xs font-semibold transition {{ $activeTab === 'checkins' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                >
                    Weekly Check-ins
                </a>
            </nav>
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

        @if ($activeTab === 'feedback')
            {{-- Member Overview Cards --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4">
                    <span class="rounded-full {{ $isOwner ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }} px-2.5 py-0.5 text-xs font-semibold">
                        {{ $team->name }} &middot; {{ $isOwner ? 'Manager Oversight' : 'Member Feedback' }}
                    </span>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Peer Feedback &amp; End-of-Project Ratings</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $isOwner
                            ? 'Click any member to give feedback and a 1–5 star rating, or review anonymous peer feedback submitted across the team.'
                            : 'View feedback from your manager and anonymous ratings from teammates, and submit 1–5 star anonymous peer ratings.' }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($memberships as $membership)
                        @php
                            $mUser = $membership->user;
                            $stats = $memberRatingStats[$mUser->id] ?? ['count' => 0, 'average' => null];
                            $isSelf = (int) $mUser->id === (int) $user->id;
                            $canSeeStats = $isOwner || $isSelf;
                        @endphp
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ (int) $mUser->id === (int) $team->created_by ? 'bg-indigo-600' : 'bg-teal-600' }}">
                                    {{ $mUser->initials() }}
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-slate-900">{{ $mUser->name }}{{ $isSelf ? ' (You)' : '' }}</p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ $membership->role }}
                                        @if ($canSeeStats)
                                            &middot;
                                            @if ($stats['average'] !== null)
                                                <span class="font-semibold text-amber-600">★ {{ $stats['average'] }}</span> ({{ $stats['count'] }})
                                            @else
                                                No ratings yet
                                            @endif
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if (! $isSelf)
                                <a
                                    href="{{ route('teams.feedback.index', ['team' => $team, 'tab' => 'feedback', 'member' => $mUser->id]) }}#give-feedback-form"
                                    class="shrink-0 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-teal-700 hover:bg-teal-50"
                                >
                                    Rate
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Give Feedback Form --}}
            <section id="give-feedback-form" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-bold text-slate-900">Give Feedback &amp; Star Rating</h2>
                <p class="mt-1 text-xs text-slate-500">Select a teammate and optionally link this rating to a completed project. Feedback from members is sent anonymously; only manager feedback shows the sender&rsquo;s name.</p>

                @if ($rateableMembers->isEmpty())
                    <p class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-xs text-slate-500">
                        Invite more members to the team before submitting peer feedback.
                    </p>
                @else
                    <form method="POST" action="{{ route('teams.feedback.store', $team) }}" class="mt-4 space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="to_user_id" class="mb-1.5 block text-xs font-semibold text-slate-700">Team member</label>
                                <select
                                    id="to_user_id"
                                    name="to_user_id"
                                    required
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none"
                                >
                                    <option value="">Choose a member...</option>
                                    @foreach ($rateableMembers as $rm)
                                        <option
                                            value="{{ $rm->user_id }}"
                                            @selected((int) old('to_user_id', $preselectedMemberId) === (int) $rm->user_id)
                                        >
                                            {{ $rm->user->name }} ({{ $rm->role }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="project_id" class="mb-1.5 block text-xs font-semibold text-slate-700">Project <span class="font-normal text-slate-400">(optional)</span></label>
                                <select
                                    id="project_id"
                                    name="project_id"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none"
                                >
                                    <option value="">General team feedback</option>
                                    @foreach ($projects as $project)
                                        <option value="{{ $project->id }}" @selected((int) old('project_id') === (int) $project->id)>
                                            {{ $project->name }}{{ $project->status === 'completed' ? ' (Completed — End-of-Project Review)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- 1–5 Star Rating Selector --}}
                        <div>
                            <span class="mb-1.5 block text-xs font-semibold text-slate-700">Overall Star Rating (1 to 5)</span>
                            <div class="flex flex-wrap items-center gap-2">
                                @for ($star = 1; $star <= 5; $star++)
                                    <label class="cursor-pointer">
                                        <input
                                            type="radio"
                                            name="rating"
                                            value="{{ $star }}"
                                            class="peer sr-only"
                                            @checked((int) old('rating', 5) === $star)
                                        >
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:border-amber-400 peer-checked:border-amber-500 peer-checked:bg-amber-50 peer-checked:text-amber-700">
                                            <span>{{ $star }}</span>
                                            <span aria-hidden="true">★</span>
                                        </span>
                                    </label>
                                @endfor
                            </div>
                        </div>

                        <div>
                            <label for="feedback_message" class="mb-1.5 block text-xs font-semibold text-slate-700">Feedback message</label>
                            <textarea
                                id="feedback_message"
                                name="message"
                                rows="3"
                                required
                                maxlength="2000"
                                placeholder="Share strengths, collaboration notes, or areas to improve..."
                                class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                            >{{ old('message') }}</textarea>
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                class="rounded-lg bg-teal-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                            >
                                Submit Feedback
                            </button>
                        </div>
                    </form>
                @endif
            </section>

            {{-- Feedback Feeds --}}
            @if ($isOwner)
                <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="mb-4 border-b border-slate-100 pb-3 text-lg font-bold text-slate-900">
                        All Team Feedback &amp; Peer Ratings ({{ $allTeamFeedback->count() }})
                    </h2>
                    @if ($allTeamFeedback->isEmpty())
                        <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
                            No feedback submitted yet.
                        </p>
                    @else
                        <div class="divide-y divide-slate-100">
                            @foreach ($allTeamFeedback as $fb)
                                <article class="flex flex-col gap-2 py-4 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-bold text-slate-900">{{ $fb->displaySenderName() }}</span>
                                            <span class="text-xs text-slate-400">&rarr;</span>
                                            <span class="text-sm font-bold text-teal-800">{{ $fb->recipient?->name }}</span>
                                            <span class="text-sm font-bold text-amber-500" title="{{ $fb->rating }} out of 5">{{ $fb->starsText() }}</span>
                                            @if ($fb->is_manager_feedback)
                                                <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-bold text-indigo-700">Manager</span>
                                            @endif
                                            @if ($fb->project)
                                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ $fb->project->name }}</span>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-sm text-slate-700">{{ $fb->message }}</p>
                                        <p class="mt-1 text-[11px] text-slate-400">{{ $fb->created_at?->format('M j, Y · g:i A') }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('teams.feedback.destroy', ['team' => $team, 'feedback' => $fb]) }}" onsubmit="return confirm('Delete this feedback entry?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-500 hover:text-rose-700 cursor-pointer">Delete</button>
                                    </form>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>
            @else
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {{-- Received Feedback --}}
                    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="mb-4 border-b border-slate-100 pb-3 text-lg font-bold text-slate-900">
                            Feedback Received ({{ $receivedFeedback->count() }})
                        </h2>
                        @if ($receivedFeedback->isEmpty())
                            <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-xs text-slate-500">
                                Feedback from your manager and teammates will appear here.
                            </p>
                        @else
                            <div class="divide-y divide-slate-100">
                                @foreach ($receivedFeedback as $fb)
                                    <article class="py-3.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-bold text-slate-900">{{ $fb->displaySenderName() }}</span>
                                            <span class="text-sm font-bold text-amber-500">{{ $fb->starsText() }}</span>
                                            @if ($fb->is_manager_feedback)
                                                <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-bold text-indigo-700">Manager</span>
                                            @endif
                                            @if ($fb->project)
                                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ $fb->project->name }}</span>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $fb->message }}</p>
                                        <p class="mt-1 text-[11px] text-slate-400">{{ $fb->created_at?->format('M j, Y · g:i A') }}</p>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>

                    {{-- Feedback Given --}}
                    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="mb-4 border-b border-slate-100 pb-3 text-lg font-bold text-slate-900">
                            Feedback I Gave ({{ $givenFeedback->count() }})
                        </h2>
                        @if ($givenFeedback->isEmpty())
                            <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-center text-xs text-slate-500">
                                Ratings you submit for teammates will appear here.
                            </p>
                        @else
                            <div class="divide-y divide-slate-100">
                                @foreach ($givenFeedback as $fb)
                                    <article class="flex items-start justify-between gap-2 py-3.5">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-bold text-teal-800">{{ $fb->recipient?->name }}</span>
                                                <span class="text-sm font-bold text-amber-500">{{ $fb->starsText() }}</span>
                                                @if ($fb->project)
                                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ $fb->project->name }}</span>
                                                @endif
                                            </div>
                                            <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $fb->message }}</p>
                                            <p class="mt-1 text-[11px] text-slate-400">{{ $fb->created_at?->format('M j, Y · g:i A') }}</p>
                                        </div>
                                        <form method="POST" action="{{ route('teams.feedback.destroy', ['team' => $team, 'feedback' => $fb]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] font-semibold text-rose-500 hover:text-rose-700 cursor-pointer">Delete</button>
                                        </form>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>
                </div>
            @endif
        @else
            {{-- Weekly Check-ins Tab --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-700">
                    {{ $team->name }} &middot; Weekly Check-in
                </span>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Weekly Check-in Form</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Share what you accomplished this week, your plan for next week, any blockers, and your confidence rating. Submitting again for the same week updates your entry.
                </p>

                <form method="POST" action="{{ route('teams.checkins.store', $team) }}" class="mt-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="week_start" class="mb-1.5 block text-xs font-semibold text-slate-700">Week starting (Monday)</label>
                            <input
                                id="week_start"
                                name="week_start"
                                type="date"
                                value="{{ old('week_start', $currentWeekStart) }}"
                                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="mood_rating" class="mb-1.5 block text-xs font-semibold text-slate-700">Week Confidence / Mood (1–5)</label>
                            <select
                                id="mood_rating"
                                name="mood_rating"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600 focus:outline-none"
                            >
                                <option value="5" @selected((int) old('mood_rating', $myCurrentCheckIn?->mood_rating ?? 4) === 5)>5 — Great progress</option>
                                <option value="4" @selected((int) old('mood_rating', $myCurrentCheckIn?->mood_rating ?? 4) === 4)>4 — Good / on track</option>
                                <option value="3" @selected((int) old('mood_rating', $myCurrentCheckIn?->mood_rating ?? 4) === 3)>3 — Okay</option>
                                <option value="2" @selected((int) old('mood_rating', $myCurrentCheckIn?->mood_rating ?? 4) === 2)>2 — Stressed / tight</option>
                                <option value="1" @selected((int) old('mood_rating', $myCurrentCheckIn?->mood_rating ?? 4) === 1)>1 — Blocked / need help</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="completed_work" class="mb-1.5 block text-xs font-semibold text-slate-700">What did you complete this week?</label>
                        <textarea
                            id="completed_work"
                            name="completed_work"
                            rows="3"
                            required
                            maxlength="3000"
                            placeholder="List key tasks, PRs, docs, or milestones finished..."
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >{{ old('completed_work', $myCurrentCheckIn?->completed_work) }}</textarea>
                    </div>

                    <div>
                        <label for="next_steps" class="mb-1.5 block text-xs font-semibold text-slate-700">What is your plan for next week?</label>
                        <textarea
                            id="next_steps"
                            name="next_steps"
                            rows="3"
                            required
                            maxlength="3000"
                            placeholder="Upcoming tasks and priorities..."
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >{{ old('next_steps', $myCurrentCheckIn?->next_steps) }}</textarea>
                    </div>

                    <div>
                        <label for="blockers" class="mb-1.5 block text-xs font-semibold text-slate-700">Blockers or help needed <span class="font-normal text-slate-400">(optional)</span></label>
                        <textarea
                            id="blockers"
                            name="blockers"
                            rows="2"
                            maxlength="2000"
                            placeholder="Anything slowing you down?"
                            class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        >{{ old('blockers', $myCurrentCheckIn?->blockers) }}</textarea>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="rounded-lg bg-teal-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                        >
                            Save Weekly Check-in
                        </button>
                    </div>
                </form>
            </section>

            {{-- Check-ins History --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="mb-4 border-b border-slate-100 pb-3 text-lg font-bold text-slate-900">
                    {{ $isOwner ? 'Team Weekly Check-ins' : 'My Check-in History' }} ({{ $checkIns->count() }})
                </h2>

                @if ($checkIns->isEmpty())
                    <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
                        No weekly check-ins submitted yet.
                    </p>
                @else
                    <div class="space-y-4">
                        @foreach ($checkIns as $checkIn)
                            <article class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p class="text-sm font-bold text-slate-900">
                                            {{ $checkIn->user?->name }}
                                            <span class="font-normal text-slate-500">&middot; Week of {{ $checkIn->week_start->format('M j, Y') }}</span>
                                        </p>
                                    </div>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $checkIn->moodBadgeClasses() }}">
                                        {{ $checkIn->moodLabel() }}
                                    </span>
                                </div>

                                <div class="mt-3 grid grid-cols-1 gap-3 text-xs md:grid-cols-2">
                                    <div class="rounded-lg bg-white p-3 border border-slate-100">
                                        <p class="font-bold uppercase tracking-wider text-emerald-700 text-[10px]">Completed This Week</p>
                                        <p class="mt-1 whitespace-pre-wrap text-slate-700">{{ $checkIn->completed_work }}</p>
                                    </div>
                                    <div class="rounded-lg bg-white p-3 border border-slate-100">
                                        <p class="font-bold uppercase tracking-wider text-sky-700 text-[10px]">Plan for Next Week</p>
                                        <p class="mt-1 whitespace-pre-wrap text-slate-700">{{ $checkIn->next_steps }}</p>
                                    </div>
                                </div>

                                @if ($checkIn->blockers)
                                    <div class="mt-2.5 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800 border border-rose-200">
                                        <strong>Blockers:</strong> {{ $checkIn->blockers }}
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
