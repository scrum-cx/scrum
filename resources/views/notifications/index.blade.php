@extends('layouts.app')

@section('title', 'Notifications & Deadline Warnings')

@section('content')
    <div class="mx-auto max-w-5xl space-y-6">
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Home</span>
                </a>
                <a
                    href="{{ route('teams.index') }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-600 shadow-xs transition hover:bg-slate-50"
                >
                    <span>Teams</span>
                </a>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('notifications.send-emails') }}">
                    @csrf
                    <button
                        type="submit"
                        class="rounded-lg bg-teal-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                    >
                        Send Email Warnings Now
                    </button>
                </form>

                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.mark-all-read') }}">
                        @csrf
                        <button
                            type="submit"
                            class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
                        >
                            Mark all read ({{ $unreadCount }})
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        {{-- Header --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Notifications &amp; Deadline Warnings</h1>
                    <p class="mt-1 text-sm text-slate-500">
                        In-app and email alerts for upcoming deadlines, overdue items, task assignments, and cross-project deadline collisions.
                    </p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                    Mail driver: {{ config('mail.default') }}
                </span>
            </div>
        </section>

        {{-- Cross-Project Deadline Collisions Panel --}}
        <section class="rounded-2xl border {{ $collisions->isNotEmpty() ? 'border-rose-300 bg-rose-50/60' : 'border-emerald-200 bg-emerald-50/50' }} p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold {{ $collisions->isNotEmpty() ? 'text-rose-900' : 'text-emerald-900' }}">
                        Deadline Collision Warnings Across Projects ({{ $collisions->count() }})
                    </h2>
                    <p class="mt-0.5 text-xs {{ $collisions->isNotEmpty() ? 'text-rose-700' : 'text-emerald-700' }}">
                        {{ $collisions->isNotEmpty()
                            ? 'Multiple projects have deadlines landing on the exact same day.'
                            : 'No cross-project deadline collisions detected right now.' }}
                    </p>
                </div>
            </div>

            @if ($collisions->isNotEmpty())
                <div class="mt-4 space-y-3">
                    @foreach ($collisions as $collision)
                        <div class="rounded-xl border border-rose-200 bg-white p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-bold text-slate-900">
                                    {{ $collision['date']->format('D, M j, Y') }}
                                </p>
                                <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold text-rose-700">
                                    {{ count($collision['project_ids']) }} projects colliding
                                </span>
                            </div>

                            <div class="mt-2.5 divide-y divide-slate-100">
                                @foreach ($collision['items'] as $item)
                                    <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-xs">
                                        <div>
                                            <span class="font-semibold text-slate-900">{{ $item['title'] }}</span>
                                            <span class="text-slate-500"> &middot; {{ $item['team_name'] }} &middot; {{ $item['project_name'] }} ({{ ucfirst($item['kind']) }})</span>
                                        </div>
                                        <a href="{{ $item['link_url'] }}" class="font-semibold text-teal-700 hover:text-teal-600">
                                            Open &rarr;
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- In-App Notification Feed --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <h2 class="text-lg font-bold text-slate-900">In-App Alerts</h2>

                <nav class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-1" aria-label="Filter notifications">
                    <a
                        href="{{ route('notifications.index', ['filter' => 'all']) }}"
                        class="rounded-md px-3 py-1 text-xs font-semibold {{ $filter !== 'unread' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        All
                    </a>
                    <a
                        href="{{ route('notifications.index', ['filter' => 'unread']) }}"
                        class="rounded-md px-3 py-1 text-xs font-semibold {{ $filter === 'unread' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Unread ({{ $unreadCount }})
                    </a>
                </nav>
            </div>

            @if ($notifications->isEmpty())
                <div class="flex min-h-[140px] flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                    <p class="text-sm font-semibold text-slate-600">
                        {{ $filter === 'unread' ? 'All caught up — no unread notifications!' : 'No notifications yet.' }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Upcoming deadlines, overdue tasks, task assignments, and cross-project collisions will appear here automatically.
                    </p>
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($notifications as $notification)
                        <article class="flex flex-col gap-3 py-4 sm:flex-row sm:items-start sm:justify-between {{ $notification->isUnread() ? 'bg-teal-50/30 -mx-2 px-2 rounded-lg' : '' }}">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide {{ $notification->badgeClasses() }}">
                                        {{ $notification->typeLabel() }}
                                    </span>
                                    @if ($notification->isUnread())
                                        <span class="h-2 w-2 rounded-full bg-teal-500" title="Unread"></span>
                                    @endif
                                    @if ($notification->emailed_at)
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                            Emailed {{ $notification->emailed_at->format('M j') }}
                                        </span>
                                    @endif
                                    <span class="text-[11px] text-slate-400">
                                        {{ $notification->created_at?->diffForHumans() }}
                                    </span>
                                </div>
                                <p class="mt-1.5 text-sm font-bold text-slate-900">{{ $notification->title }}</p>
                                <p class="mt-0.5 text-xs leading-relaxed text-slate-600">{{ $notification->message }}</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                @if ($notification->link_url)
                                    <a
                                        href="{{ $notification->link_url }}"
                                        class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-teal-700 hover:bg-slate-50"
                                    >
                                        View
                                    </a>
                                @endif

                                @if ($notification->isUnread())
                                    <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                            Mark read
                                        </button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('notifications.destroy', $notification) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-md border border-rose-200 bg-white px-2.5 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">
                                        Dismiss
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endsection
