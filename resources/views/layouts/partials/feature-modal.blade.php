<div
    id="feature-placeholder-modal"
    class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
    role="dialog"
    aria-modal="true"
    aria-labelledby="feature-modal-title"
>
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800">
                    Feature Pending Implementation
                </span>
                <h3 id="feature-modal-title" class="mt-2 text-lg font-bold text-slate-900">
                    Feature
                </h3>
            </div>
            <button
                type="button"
                data-modal-close
                aria-label="Close modal"
                class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
            >
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <p id="feature-modal-description" class="mt-3 text-sm leading-relaxed text-slate-600">
            This feature placeholder is wired into the navigation layout and will be implemented incrementally.
        </p>

        <div class="mt-6 flex justify-end">
            <button
                type="button"
                data-modal-close
                class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
            >
                <span>&larr;</span>
                <span id="feature-modal-back-label">Back</span>
            </button>
        </div>
    </div>
</div>
