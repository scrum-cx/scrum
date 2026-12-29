@extends('layouts.app')

@section('title', 'Notifications and Deadlines')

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

        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3 text-sm font-medium text-teal-900">
                {{ session('status') }}
            </div>
        @endif

        {{-- Unified Notifications and Deadlines Section --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Notifications and Deadlines</h1>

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

            @if ($collisions->isEmpty() && $notifications->isEmpty())
                <div class="flex min-h-[160px] items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                    <p class="text-sm font-semibold text-slate-500">
                        {{ $filter === 'unread' ? 'All caught up — no unread notifications.' : 'No notifications or deadline alerts.' }}
                    </p>
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    {{-- Active Cross-Project Deadline Collisions --}}
                    @foreach ($collisions as $collision)
                        <article class="-mx-2 rounded-lg bg-rose-50/50 px-3 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-700">
                                        Deadline Collision
                                    </span>
                                    <span class="text-xs font-semibold text-slate-700">
                                        {{ $collision['date']->format('D, M j, Y') }}
                                    </span>
                                </div>
                                <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold text-rose-700">
                                    {{ count($collision['project_ids']) }} projects colliding
                                </span>
                            </div>

                            <div class="mt-2 space-y-1.5">
                                @foreach ($collision['items'] as $item)
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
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
                        </article>
                    @endforeach

                    {{-- Notifications & Deadline Alerts --}}
                    @foreach ($notifications as $notification)
                        <article class="flex flex-col gap-3 py-4 sm:flex-row sm:items-start sm:justify-between {{ $notification->isUnread() ? 'bg-teal-50/30 -mx-2 px-3 rounded-lg' : '' }}">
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
