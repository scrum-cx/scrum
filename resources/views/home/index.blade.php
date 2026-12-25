@extends('layouts.app')

@section('title', 'Home')

@section('content')
    <div class="space-y-6">
        {{-- Top AI Summary / Welcome Card (Image 2 + PDF p.2) --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="mb-2 flex items-center gap-2.5">
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $user->isManager() ? 'bg-indigo-100 text-indigo-700' : 'bg-teal-100 text-teal-700' }}">
                            {{ $user->roleLabel() }} Account
                        </span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                            AI Summary &middot; Pending Setup
                        </span>
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                        Welcome Back, {{ $user->name }}
                    </h1>
                    <p class="mt-2 text-sm font-medium text-slate-700">
                        You have the following tasks left:
                    </p>
                </div>

                <a
                    href="{{ route('teams.index') }}"
                    class="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                >
                    <span>Open Teams Workspace</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5">
                <ol class="list-decimal space-y-2 pl-5 text-sm text-slate-400">
                    <li>Task summary from each team&rsquo;s projects will appear here.</li>
                    <li>Upcoming deadline alerts and Gemini AI suggested next steps will appear here.</li>
                </ol>
            </div>
        </section>

        {{-- Two-Column Grid Matching Home Wireframe (Checklist + Pending Tasks) --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Left: Checklist --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Checklist</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Onboarding checklist, pending task alerts, and unread messages from all teams.
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                        Placeholder
                    </span>
                </div>

                <div class="flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                    <svg class="mb-3 h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    <p class="text-sm font-semibold text-slate-600">No checklist items or alerts yet</p>
                    <p class="mt-1 max-w-xs text-xs text-slate-500">
                        Pending notifications, onboarding steps, and unread messages across all teams will appear here once features are implemented.
                    </p>
                </div>
            </section>

            {{-- Right: Pending Tasks --}}
            <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">Pending Tasks</h2>
                        <p class="mt-1 text-xs text-slate-500">
                            Undone tasks assigned across all teams and projects.
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                        Placeholder
                    </span>
                </div>

                <div class="flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-100/70 p-6 text-center">
                    <svg class="mb-3 h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <p class="text-sm font-semibold text-slate-600">No pending tasks yet</p>
                    <p class="mt-1 max-w-xs text-xs text-slate-500">
                        Your undone tasks and upcoming deadlines from all teams will be listed here once project and task features are added.
                    </p>
                </div>
            </section>
        </div>
    </div>
@endsection
