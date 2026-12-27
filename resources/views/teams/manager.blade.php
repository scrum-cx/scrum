@extends('layouts.app')

@section('title', 'Teams (Manager)')

@section('content')
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-5 py-3.5 text-sm text-teal-900 shadow-sm">
                <p class="font-semibold">{{ session('status') }}</p>
                @if (session('new_invite_url'))
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input
                            id="created-team-invite-link"
                            type="text"
                            readonly
                            value="{{ session('new_invite_url') }}"
                            class="w-full rounded-lg border border-teal-300 bg-white px-3 py-2 text-xs font-mono text-slate-800 focus:outline-none"
                        >
                        <button
                            type="button"
                            data-copy-target="created-team-invite-link"
                            class="shrink-0 rounded-lg bg-teal-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-600 cursor-pointer"
                        >
                            Copy invite link
                        </button>
                    </div>
                @endif
            </div>
        @endif

        {{-- Team Sub-Header Ribbon --}}
        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                {{-- Left: Current Team Name + Team Members --}}
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl font-bold tracking-tight text-slate-900">
                        {{ $currentTeam ? $currentTeam->name : 'No Team Yet' }}
                    </h1>
                    <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
                        Manager View
                    </span>

                    @if ($currentTeam)
                        <a
                            href="{{ route('teams.members.index', $currentTeam) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100"
                        >
                            <span>Team Members</span>
                            <span class="rounded-full bg-slate-200 px-1.5 py-0.5 text-[11px] font-bold text-slate-700">
                                {{ $currentTeam->memberships_count ?? $currentTeam->memberships()->count() }}
                            </span>
                        </a>
                    @else
                        <span class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-semibold text-slate-400">
                            Team Members
                        </span>
                    @endif
                </div>

                {{-- Right: Change Team, Create new team, Team Settings --}}
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative">
                        <button
                            type="button"
                            data-dropdown-toggle="manager-change-team-menu"
                            aria-expanded="false"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
                        >
                            <span>Change Team</span>
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div
                            id="manager-change-team-menu"
                            data-dropdown-menu
                            class="hidden absolute right-0 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 text-slate-700 shadow-lg z-30"
                        >
                            <p class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                Your Teams ({{ $teams->count() }})
                            </p>
                            @forelse ($teams as $teamOption)
                                <a
                                    href="{{ route('teams.show', $teamOption) }}"
                                    class="flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm transition {{ $currentTeam && $currentTeam->id === $teamOption->id ? 'bg-teal-50 font-semibold text-teal-800' : 'text-slate-700 hover:bg-slate-100' }}"
                                >
                                    <span class="truncate">{{ $teamOption->name }}</span>
                                    <span class="shrink-0 text-[11px] text-slate-400">{{ $teamOption->memberships_count }}</span>
                                </a>
                            @empty
                                <p class="mx-1 mb-1 mt-1 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-3 text-xs text-slate-500">
                                    Teams you create will appear here.
                                </p>
                            @endforelse
                        </div>
                    </div>

                    <a
                        href="{{ route('teams.create') }}"
                        class="rounded-lg bg-teal-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-teal-500"
                    >
                        Create new team
                    </a>

                    @if ($currentTeam)
                        <a
                            href="{{ route('teams.settings', $currentTeam) }}"
                            class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            Team Settings
                        </a>
                    @else
                        <span class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-semibold text-slate-400">
                            Team Settings
                        </span>
                    @endif
                </div>
            </div>
        </section>

        @include('teams.partials.ongoing-call-banner')

        @if (! $currentTeam)
            <section class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center shadow-sm">
                <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-teal-50 text-teal-600">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-slate-900">Create your first team</h2>
                <p class="mx-auto mt-2 max-w-md text-sm text-slate-500">
                    Start by creating a team. You will receive an invite link to share with your members, and you can assign custom roles like Employee, Student, or Teacher.
                </p>
                <a
                    href="{{ route('teams.create') }}"
                    class="mt-6 inline-flex items-center rounded-lg bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-500"
                >
                    + Create new team
                </a>
            </section>
        @else
            {{-- Main 2-Column Workspace Layout --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                {{-- Left Column: Project Box + Feature Action Buttons --}}
                <div class="space-y-6 lg:col-span-8">
                    {{-- Project Workspace Box --}}
                    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <h2 class="text-lg font-bold text-slate-900">
                                    {{ $currentProject ? $currentProject->name : 'No Projects Yet' }}
                                </h2>

                                @if ($currentProject)
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $currentProject->statusBadgeClasses() }}">
                                        {{ $currentProject->statusLabel() }}
                                    </span>
                                @endif

                                <div class="relative">
                                    <button
                                        type="button"
                                        data-dropdown-toggle="manager-change-project-menu"
                                        aria-expanded="false"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 cursor-pointer"
                                    >
                                        <span>View Other Projects ({{ $projects->count() }})</span>
                                        <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                    <div
                                        id="manager-change-project-menu"
                                        data-dropdown-menu
                                        class="hidden absolute left-0 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 text-slate-700 shadow-lg z-30"
                                    >
                                        <p class="px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                            Projects ({{ $projects->count() }})
                                        </p>
                                        @forelse ($projects as $projectOption)
                                            <a
                                                href="{{ route('teams.projects.show', ['team' => $currentTeam, 'project' => $projectOption]) }}"
                                                class="flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm transition {{ $currentProject && $currentProject->id === $projectOption->id ? 'bg-teal-50 font-semibold text-teal-800' : 'text-slate-700 hover:bg-slate-100' }}"
                                            >
                                                <span class="truncate">{{ $projectOption->name }}</span>
                                                <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $projectOption->statusBadgeClasses() }}">
                                                    {{ $projectOption->statusLabel() }}
                                                </span>
                                            </a>
                                        @empty
                                            <p class="mx-1 mb-1 mt-1 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-3 text-xs text-slate-500">
                                                Projects created under this team will appear here.
                                            </p>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($currentProject)
                                    <a
                                        href="{{ route('teams.projects.settings', ['team' => $currentTeam, 'project' => $currentProject]) }}"
                                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                    >
                                        Project Settings
                                    </a>
                                @else
                                    <span class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-400">
                                        Project Settings
                                    </span>
                                @endif
                                <a
                                    href="{{ route('teams.projects.create', $currentTeam) }}"
                                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800"
                                >
                                    Create new project
                                </a>
                            </div>
                        </div>

                        @if ($projects->count() > 1)
                            <div class="mt-4 flex flex-wrap items-center gap-2">
                                @foreach ($projects as $projectTab)
                                    <a
                                        href="{{ route('teams.projects.show', ['team' => $currentTeam, 'project' => $projectTab]) }}"
                                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition {{ $currentProject && $currentProject->id === $projectTab->id ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                                    >
                                        <span>{{ $projectTab->name }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif

                        @if (! $currentProject)
                            <div class="mt-5 flex min-h-[160px] flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                                <p class="text-sm font-semibold text-slate-700">No projects under {{ $currentTeam->name }} yet</p>
                                <p class="mt-1 max-w-sm text-xs text-slate-500">
                                    Create your first project to organize workstreams and assign team members.
                                </p>
                                <a
                                    href="{{ route('teams.projects.create', $currentTeam) }}"
                                    class="mt-4 rounded-lg bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-500"
                                >
                                    + Create new project
                                </a>
                            </div>
                        @else
                            @if ($currentProject->description || $currentProject->deadline)
                                <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 bg-slate-50 px-4 py-2.5 text-xs text-slate-600">
                                    <p class="min-w-0 flex-1">{{ $currentProject->description ?: 'No project description yet.' }}</p>
                                    @if ($currentProject->deadline)
                                        <span class="shrink-0 rounded-full bg-white px-2.5 py-0.5 font-semibold text-slate-700 border border-slate-200">
                                            Due {{ $currentProject->deadline->format('M j, Y') }}
                                        </span>
                                    @endif
                                </div>
                            @endif

                            @include('teams.partials.board-preview')
                        @endif
                    </section>

                    {{-- Action Buttons Below Project Box --}}
                    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3">
                        <a
                            href="{{ route('teams.meetings.index', $currentTeam) }}"
                            class="block rounded-xl border {{ isset($ongoingMeeting) && $ongoingMeeting ? 'border-emerald-300 bg-emerald-50/60' : 'border-slate-200 bg-white' }} p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-bold text-slate-900">Meetings</p>
                                @if (isset($ongoingMeeting) && $ongoingMeeting)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Live
                                    </span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ isset($ongoingMeeting) && $ongoingMeeting ? 'Call ongoing — click to join' : 'Scheduler, audio call & notes' }}
                            </p>
                        </a>

                        <a
                            href="{{ route('teams.analytics.index', $currentTeam) }}"
                            class="block rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow"
                        >
                            <p class="text-sm font-bold text-slate-900">Analytics Dashboard</p>
                            <p class="mt-1 text-xs text-slate-500">Team health, trends &amp; exports</p>
                        </a>

                        <a
                            href="{{ route('teams.contributions.index', $currentTeam) }}"
                            class="block rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow"
                        >
                            <p class="text-sm font-bold text-slate-900">See others contribution</p>
                            <p class="mt-1 text-xs text-slate-500">Completed tasks &amp; PDF report</p>
                        </a>

                        <button
                            type="button"
                            data-coming-soon="Team Folder"
                            data-coming-soon-desc="Shared workspace folder where team members can upload files with uploader name, date, and version history."
                            data-coming-soon-back="Back to Team"
                            class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow cursor-pointer"
                        >
                            <p class="text-sm font-bold text-slate-900">Team Folder</p>
                            <p class="mt-1 text-xs text-slate-500">Shared files &amp; versioning</p>
                        </button>

                        <button
                            type="button"
                            data-coming-soon="Support"
                            data-coming-soon-desc="View support requests submitted by team members and mark resolved requests as solved."
                            data-coming-soon-back="Back to Team"
                            class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow cursor-pointer"
                        >
                            <p class="text-sm font-bold text-slate-900">Support</p>
                            <p class="mt-1 text-xs text-slate-500">Manage member issue requests</p>
                        </button>

                        <button
                            type="button"
                            data-coming-soon="Feedbacks"
                            data-coming-soon-desc="Select any team member to leave feedback messages and 1–5 star ratings, and review peer feedback across the team."
                            data-coming-soon-back="Back to Team"
                            class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-teal-400 hover:shadow cursor-pointer"
                        >
                            <p class="text-sm font-bold text-slate-900">Feedbacks</p>
                            <p class="mt-1 text-xs text-slate-500">Peer ratings &amp; feedback messages</p>
                        </button>
                    </section>
                </div>

                {{-- Right Column: Messages Sidebar --}}
                <div class="lg:col-span-4">
                    @include('teams.partials.messages-sidebar')
                </div>
            </div>
        @endif
    </div>
@endsection
