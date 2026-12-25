<aside class="flex h-full flex-col rounded-2xl border border-slate-200 bg-slate-200/70 p-5 shadow-sm">
    <div class="mb-5 flex items-center justify-between">
        <h3 class="text-lg font-bold text-slate-900">Messages</h3>
        <span class="rounded-full bg-white/80 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">Preview</span>
    </div>

    <div class="flex-1 space-y-5">
        {{-- Team Channel Preview --}}
        <div>
            <h4 class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">Team</h4>
            <button
                type="button"
                data-coming-soon="Team Messages"
                data-coming-soon-desc="Opens the full two-pane Messages window with the team group channel selected, supporting text, media, file attachments, and polls."
                data-coming-soon-back="Back to Team"
                class="w-full rounded-xl border border-dashed border-slate-300 bg-white/90 p-4 text-left transition hover:border-teal-400 hover:bg-white cursor-pointer"
            >
                <p class="text-sm font-semibold text-slate-700">Team Group Chat</p>
                <p class="mt-1 text-xs text-slate-400">Recent team messages will appear here.</p>
            </button>
        </div>

        {{-- DMs Preview --}}
        <div>
            <h4 class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-600">DMs</h4>
            <button
                type="button"
                data-coming-soon="Direct Messages"
                data-coming-soon-desc="Opens the full two-pane Messages window listing individual DMs in the left pane and the active conversation with text, media, files, and polls on the right."
                data-coming-soon-back="Back to Team"
                class="w-full rounded-xl border border-dashed border-slate-300 bg-white/90 p-4 text-left transition hover:border-teal-400 hover:bg-white cursor-pointer"
            >
                <p class="text-sm font-semibold text-slate-700">Recent DMs</p>
                <p class="mt-1 text-xs text-slate-400">No direct messages yet.</p>
            </button>
        </div>
    </div>

    <div class="mt-6 border-t border-slate-300/80 pt-4">
        <button
            type="button"
            data-coming-soon="All Messages"
            data-coming-soon-desc="Dedicated Message Page with a left pane listing the team group chat and individual DMs, and a right pane supporting texting, media/file uploads, and polls."
            data-coming-soon-back="Back to Team"
            class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
        >
            Show all messages
        </button>
    </div>
</aside>
