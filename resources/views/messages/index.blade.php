@extends('layouts.app')

@section('title', 'Messages — ' . $team->name)

@section('content')
    <div class="space-y-4">
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a
                    href="{{ route('teams.show', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Team</span>
                </a>
                <div>
                    <h1 class="text-lg font-bold text-slate-900">Messages</h1>
                    <p class="text-xs text-slate-500">{{ $team->name }}</p>
                </div>
            </div>

            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200 px-3 py-1 text-xs font-semibold text-emerald-700">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                <span>Live sync (3s)</span>
            </span>
        </div>

        {{-- Two-Pane Messages Window (PDF p.5) --}}
        <div
            id="messages-app"
            data-feed-url="{{ route('teams.messages.feed', $team) }}"
            data-store-url="{{ route('teams.messages.store', $team) }}"
            data-poll-store-url="{{ route('teams.polls.store', $team) }}"
            data-dm-id="{{ $activeDmUser?->id ?? '' }}"
            data-last-message-id="{{ $lastMessageId }}"
            class="grid min-h-[600px] grid-cols-1 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:grid-cols-12"
        >
            {{-- Left Pane: Team Group Channel + Individual DMs --}}
            <aside class="border-b border-slate-200 bg-slate-50 lg:col-span-4 lg:border-b-0 lg:border-r">
                <div class="border-b border-slate-200 px-4 py-3.5">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Channels &amp; Direct Messages</h2>
                </div>

                <div class="max-h-[540px] divide-y divide-slate-200/70 overflow-y-auto">
                    {{-- Team Group Message --}}
                    <div class="p-2">
                        <p class="px-2.5 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Team</p>
                        <a
                            href="{{ route('teams.messages.index', $team) }}"
                            class="block rounded-xl px-3 py-2.5 transition {{ ! $activeDmUser ? 'bg-teal-600 text-white shadow-xs' : 'text-slate-800 hover:bg-white' }}"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm font-bold"># {{ $team->name }}</span>
                                @if ($latestTeamMessage)
                                    <span class="shrink-0 text-[10px] {{ ! $activeDmUser ? 'text-teal-100' : 'text-slate-400' }}">
                                        {{ $latestTeamMessage->created_at->format('M j') }}
                                    </span>
                                @endif
                            </div>
                            <p class="mt-0.5 truncate text-xs {{ ! $activeDmUser ? 'text-teal-50' : 'text-slate-500' }}">
                                {{ $latestTeamMessage ? $latestTeamMessage->sender->name . ': ' . $latestTeamMessage->previewText() : 'Start a team conversation...' }}
                            </p>
                        </a>
                    </div>

                    {{-- Individual DMs --}}
                    <div class="p-2">
                        <p class="px-2.5 pb-1.5 pt-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">DMs</p>
                        @forelse ($dmThreads as $thread)
                            @php
                                $isActive = $activeDmUser && (int) $activeDmUser->id === (int) $thread['user']->id;
                            @endphp
                            <a
                                href="{{ route('teams.messages.index', ['team' => $team, 'dm' => $thread['user']->id]) }}"
                                class="mb-1 flex items-start gap-2.5 rounded-xl px-3 py-2.5 transition {{ $isActive ? 'bg-teal-600 text-white shadow-xs' : 'text-slate-800 hover:bg-white' }}"
                            >
                                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $isActive ? 'bg-white text-teal-700' : 'bg-slate-800 text-white' }}">
                                    {{ $thread['user']->initials() }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="truncate text-sm font-semibold">{{ $thread['user']->name }}</span>
                                        <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $isActive ? 'bg-teal-500 text-white' : 'bg-slate-200 text-slate-600' }}">
                                            {{ $thread['role'] }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 truncate text-xs {{ $isActive ? 'text-teal-50' : 'text-slate-500' }}">
                                        {{ $thread['latest'] ? $thread['latest']->previewText() : 'No messages yet' }}
                                    </p>
                                </div>
                            </a>
                        @empty
                            <p class="px-3 py-4 text-xs text-slate-500">
                                Invite team members to start direct messages.
                            </p>
                        @endforelse
                    </div>
                </div>
            </aside>

            {{-- Right Pane: Active Conversation + Composer --}}
            <section class="flex h-[600px] flex-col lg:col-span-8">
                {{-- Active Thread Header --}}
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-5 py-3.5">
                    @if ($activeDmUser)
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-bold text-white">
                                {{ $activeDmUser->initials() }}
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-sm font-bold text-slate-900">{{ $activeDmUser->name }}</h2>
                                <p class="text-xs text-slate-500">Direct Message &middot; {{ $activeDmRole }}</p>
                            </div>
                        </div>
                    @else
                        <div>
                            <h2 class="text-sm font-bold text-slate-900"># {{ $team->name }}</h2>
                            <p class="text-xs text-slate-500">Team group chat — visible to all team members</p>
                        </div>
                    @endif
                </div>

                {{-- Messages Feed --}}
                <div id="messages-scroll-area" class="flex-1 overflow-y-auto bg-slate-100/70 p-4 sm:p-5">
                    <div id="messages-empty-state" class="{{ count($initialMessages) > 0 ? 'hidden' : '' }} flex h-full flex-col items-center justify-center text-center">
                        <p class="text-sm font-semibold text-slate-600">No messages yet</p>
                        <p class="mt-1 max-w-xs text-xs text-slate-500">
                            Send a text message, share media or a file, or create a poll below.
                        </p>
                    </div>
                    <div id="messages-list" class="space-y-4"></div>
                </div>

                {{-- Error Banner --}}
                <div id="message-error-box" class="hidden border-t border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700" role="alert"></div>

                {{-- Inline Create Poll Composer --}}
                <div id="poll-composer-panel" class="hidden border-t border-slate-200 bg-indigo-50/50 p-4">
                    <form id="poll-composer-form" class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-indigo-800">Create a Poll</h3>
                            <button type="button" id="poll-cancel-btn" class="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer">
                                Cancel
                            </button>
                        </div>
                        <input
                            id="poll-question-input"
                            name="question"
                            type="text"
                            maxlength="255"
                            placeholder="Ask a question..."
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                        >
                        <div id="poll-options-container" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <input type="text" name="options[]" maxlength="160" placeholder="Option 1" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-teal-600 focus:outline-none">
                            <input type="text" name="options[]" maxlength="160" placeholder="Option 2" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-teal-600 focus:outline-none">
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <button
                                type="button"
                                id="poll-add-option-btn"
                                class="rounded-lg border border-indigo-200 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 cursor-pointer"
                            >
                                + Add option
                            </button>
                            <button
                                type="submit"
                                class="rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 cursor-pointer"
                            >
                                Post Poll
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Selected Attachment Preview Chip --}}
                <div id="message-file-chip" class="hidden flex items-center justify-between gap-2 border-t border-slate-200 bg-teal-50 px-4 py-2 text-xs text-teal-900">
                    <span class="truncate">Attachment: <strong id="message-file-chip-name"></strong></span>
                    <button type="button" id="message-file-clear" class="font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
                        Remove
                    </button>
                </div>

                {{-- Composer Bar (PDF p.5: text box + media/file + poll) --}}
                <form id="message-composer-form" class="border-t border-slate-200 bg-white p-3" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="recipient_id" value="{{ $activeDmUser?->id ?? '' }}">

                    <div class="flex items-end gap-2">
                        {{-- Media / File Upload --}}
                        <label
                            title="Attach media or file"
                            class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-600 transition hover:border-teal-400 hover:text-teal-700"
                        >
                            <input
                                id="message-attachment-input"
                                type="file"
                                name="attachment"
                                class="sr-only"
                                accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
                            >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                            </svg>
                        </label>

                        {{-- Create Poll Toggle --}}
                        <button
                            id="poll-toggle-btn"
                            type="button"
                            title="Create a poll"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-600 transition hover:border-indigo-400 hover:text-indigo-700 cursor-pointer"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                            </svg>
                        </button>

                        {{-- Message Text Box --}}
                        <textarea
                            id="message-body-input"
                            name="body"
                            rows="1"
                            maxlength="4000"
                            placeholder="Write a message... (Enter to send)"
                            class="max-h-28 min-h-[40px] flex-1 resize-y rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20"
                        ></textarea>

                        {{-- Send --}}
                        <button
                            id="message-send-btn"
                            type="submit"
                            class="h-10 shrink-0 rounded-lg bg-teal-600 px-4 text-sm font-semibold text-white transition hover:bg-teal-500 disabled:opacity-60 cursor-pointer"
                        >
                            Send
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <script id="messages-initial-data" type="application/json">@json($initialMessages)</script>
@endsection
