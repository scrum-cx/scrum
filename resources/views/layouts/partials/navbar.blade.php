@php
    $user = auth()->user();
    $isHome = request()->routeIs('home');
    $isTeams = request()->routeIs('teams.*');
@endphp

<header class="sticky top-0 z-40 border-b border-neutral-800 bg-neutral-950 text-white">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        {{-- Left: Logo + Main Navigation --}}
        <div class="flex items-center gap-6 sm:gap-10">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-teal-600 text-sm font-bold text-white shadow-sm">
                    S
                </span>
                <span class="text-base font-bold tracking-tight text-white">Scrum</span>
            </a>

            <nav class="flex items-center gap-1 sm:gap-2" aria-label="Primary navigation">
                <a
                    href="{{ route('home') }}"
                    class="rounded-md px-3 py-2 text-sm font-semibold transition {{ $isHome ? 'bg-neutral-800 text-white border-b-2 border-teal-400' : 'text-neutral-300 hover:bg-neutral-900 hover:text-white' }}"
                >
                    Home
                </a>
                <a
                    href="{{ route('teams.index') }}"
                    class="rounded-md px-3 py-2 text-sm font-semibold transition {{ $isTeams ? 'bg-neutral-800 text-white border-b-2 border-teal-400' : 'text-neutral-300 hover:bg-neutral-900 hover:text-white' }}"
                >
                    Teams
                </a>
            </nav>
        </div>

        {{-- Right: Notification & Profile Dropdowns --}}
        <div class="flex items-center gap-2 sm:gap-4">
            {{-- Notification Dropdown --}}
            <div class="relative">
                <button
                    type="button"
                    data-dropdown-toggle="navbar-notifications-menu"
                    aria-expanded="false"
                    class="relative inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-semibold text-neutral-200 transition hover:bg-neutral-900 hover:text-white cursor-pointer"
                >
                    <svg class="h-4 w-4 text-neutral-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                    <span class="hidden sm:inline">Notification</span>
                    @if (($navUnreadCount ?? 0) > 0)
                        <span class="inline-flex min-w-[20px] items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-bold text-white">
                            {{ $navUnreadCount > 99 ? '99+' : $navUnreadCount }}
                        </span>
                    @endif
                </button>

                <div
                    id="navbar-notifications-menu"
                    data-dropdown-menu
                    class="hidden absolute right-0 mt-2 w-80 sm:w-96 rounded-xl border border-slate-200 bg-white p-3 text-slate-800 shadow-lg"
                >
                    <div class="mb-2 flex items-center justify-between border-b border-slate-100 px-1 pb-2">
                        <span class="text-sm font-bold text-slate-900">Notifications</span>
                        @if (($navUnreadCount ?? 0) > 0)
                            <form method="POST" action="{{ route('notifications.mark-all-read') }}">
                                @csrf
                                <button type="submit" class="text-[11px] font-semibold text-teal-700 hover:text-teal-600 cursor-pointer">
                                    Mark all read
                                </button>
                            </form>
                        @endif
                    </div>

                    @if (($navNotifications ?? collect())->isEmpty())
                        <p class="px-2 py-4 text-center text-xs leading-relaxed text-slate-500">
                            No deadline alerts yet — upcoming deadlines and collision warnings will appear here.
                        </p>
                    @else
                        <div class="max-h-72 divide-y divide-slate-100 overflow-y-auto">
                            @foreach ($navNotifications as $navItem)
                                <a
                                    href="{{ $navItem->link_url ?: route('notifications.index') }}"
                                    class="block rounded-lg px-2 py-2.5 transition hover:bg-slate-50 {{ $navItem->isUnread() ? 'bg-teal-50/40' : '' }}"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $navItem->badgeClasses() }}">
                                            {{ $navItem->typeLabel() }}
                                        </span>
                                        <span class="text-[10px] text-slate-400">{{ $navItem->created_at?->diffForHumans() }}</span>
                                    </div>
                                    <p class="mt-1 truncate text-xs font-bold text-slate-900">{{ $navItem->title }}</p>
                                    <p class="mt-0.5 line-clamp-2 text-[11px] text-slate-500">{{ $navItem->message }}</p>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-2 border-t border-slate-100 pt-2">
                        <a
                            href="{{ route('notifications.index') }}"
                            class="block rounded-lg bg-slate-900 px-3 py-2 text-center text-xs font-semibold text-white transition hover:bg-slate-800"
                        >
                            View all notifications &amp; collisions &rarr;
                        </a>
                    </div>
                </div>
            </div>

            {{-- Profile Dropdown --}}
            <div class="relative">
                <button
                    type="button"
                    data-dropdown-toggle="navbar-profile-menu"
                    aria-expanded="false"
                    class="inline-flex items-center gap-2 rounded-md px-2.5 py-1.5 text-sm font-semibold text-neutral-200 transition hover:bg-neutral-900 hover:text-white cursor-pointer"
                >
                    @if ($user->avatarUrl())
                        <img
                            src="{{ $user->avatarUrl() }}"
                            alt="{{ $user->name }}"
                            class="h-7 w-7 rounded-full object-cover border border-neutral-700"
                        >
                    @else
                        <span class="flex h-7 w-7 items-center justify-center rounded-full bg-teal-600 text-xs font-bold text-white">
                            {{ $user->initials() }}
                        </span>
                    @endif
                    <span class="hidden sm:inline">Profile</span>
                    <svg class="h-4 w-4 text-neutral-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div
                    id="navbar-profile-menu"
                    data-dropdown-menu
                    class="hidden absolute right-0 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 text-slate-800 shadow-lg"
                >
                    <div class="border-b border-slate-100 px-3 py-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $user->isManager() ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                                {{ $user->roleLabel() }}
                            </span>
                        </div>
                        <p class="mt-0.5 truncate text-xs text-slate-500">{{ $user->email }}</p>
                    </div>

                    <div class="py-1">
                        <a
                            href="{{ route('profile.edit') }}"
                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100"
                        >
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Profile Settings</span>
                        </a>
                    </div>

                    <div class="border-t border-slate-100 pt-1">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium text-rose-600 transition hover:bg-rose-50 cursor-pointer"
                            >
                                <svg class="h-4 w-4 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>Log out</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>
