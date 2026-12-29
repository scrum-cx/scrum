@extends('layouts.app')

@section('title', $file->name . ' — Version History')

@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ $backUrl }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>Back to Team Folder</span>
                </a>
                <a
                    href="{{ route('teams.show', $team) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-600 shadow-xs transition hover:bg-slate-50"
                >
                    <span>Back to Team</span>
                </a>
            </div>

            <span class="rounded-full bg-indigo-100 px-3 py-1 text-xs font-bold text-indigo-700">
                Latest: v{{ $file->current_version }}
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

        {{-- File Header + Upload New Version --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-teal-700">
                {{ $team->name }}{{ $file->folder ? ' / ' . $file->folder->name : ' / Root' }}
            </p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $file->name }}</h1>
            <p class="mt-1 text-xs text-slate-500">
                Created by {{ $file->creator?->name }} &middot; Latest upload by {{ $file->uploader?->name }} on {{ $file->updated_at?->format('M j, Y · g:i A') }}
            </p>

            <form
                method="POST"
                action="{{ route('teams.folder.files.versions.store', ['team' => $team, 'file' => $file]) }}"
                enctype="multipart/form-data"
                class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4"
            >
                @csrf
                <p class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-700">Upload New Version (v{{ $file->current_version + 1 }})</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <input
                        type="file"
                        name="file"
                        required
                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-2.5 file:rounded-md file:border-0 file:bg-teal-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-teal-700"
                    >
                    <input
                        type="text"
                        name="note"
                        maxlength="255"
                        placeholder="What changed in this version? (optional)"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                    >
                </div>
                <div class="mt-3 flex justify-end">
                    <button
                        type="submit"
                        class="rounded-lg bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                    >
                        Upload Version v{{ $file->current_version + 1 }}
                    </button>
                </div>
            </form>
        </section>

        {{-- Version History List --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 border-b border-slate-100 pb-3 text-lg font-bold text-slate-900">
                Version History ({{ $file->versions->count() }})
            </h2>

            <div class="divide-y divide-slate-100">
                @foreach ($file->versions as $version)
                    @php
                        $isLatest = (int) $version->version_number === (int) $file->current_version;
                    @endphp
                    <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $isLatest ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-700' }}">
                                    v{{ $version->version_number }}{{ $isLatest ? ' · Latest' : '' }}
                                </span>
                                <span class="truncate text-sm font-semibold text-slate-900">{{ $version->original_name }}</span>
                                <span class="text-xs text-slate-400">({{ $version->formattedSize() }})</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                Uploaded by <strong class="text-slate-700">{{ $version->uploader?->name ?? 'Unknown' }}</strong>
                                on {{ $version->created_at?->format('M j, Y · g:i A') }}
                            </p>
                            @if ($version->note)
                                <p class="mt-1 text-xs text-slate-600">{{ $version->note }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            @if ($version->isInlinePreviewable())
                                <a
                                    href="{{ route('teams.folder.files.versions.download', ['team' => $team, 'file' => $file, 'version' => $version]) }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    Preview
                                </a>
                            @endif

                            <a
                                href="{{ route('teams.folder.files.versions.drive', ['team' => $team, 'file' => $file, 'version' => $version]) }}"
                                target="_blank"
                                rel="noopener"
                                class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100"
                            >
                                Add to Google Drive
                            </a>

                            <a
                                href="{{ route('teams.folder.files.versions.download', ['team' => $team, 'file' => $file, 'version' => $version, 'download' => 1]) }}"
                                class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Download
                            </a>

                            @if (! $isLatest)
                                <form
                                    method="POST"
                                    action="{{ route('teams.folder.files.versions.restore', ['team' => $team, 'file' => $file, 'version' => $version]) }}"
                                    onsubmit="return confirm('Restore v{{ $version->version_number }} as the new latest version?');"
                                >
                                    @csrf
                                    <button
                                        type="submit"
                                        class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
                                    >
                                        Restore
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
@endsection
