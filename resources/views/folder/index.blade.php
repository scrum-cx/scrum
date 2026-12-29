@extends('layouts.app')

@section('title', 'Team Folder — ' . $team->name)

@section('content')
    <div class="space-y-6">
        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('teams.show', $team) }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <span aria-hidden="true">&larr;</span>
                <span>Back to Team</span>
            </a>

            <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-700">
                {{ $team->name }} &middot; Team Folder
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

        {{-- Header & Breadcrumbs --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Team Folder</h1>
                    <p class="mt-1 text-xs text-slate-500">
                        Any team member can create folders, upload files, and push new versions. All uploads show the uploader&rsquo;s name, date, and time.
                    </p>
                </div>
            </div>

            {{-- Breadcrumbs --}}
            <nav class="mt-4 flex flex-wrap items-center gap-1.5 rounded-lg bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-600" aria-label="Folder path">
                <a href="{{ route('teams.folder.index', $team) }}" class="hover:text-teal-700 {{ ! $currentFolder ? 'text-teal-700' : '' }}">
                    {{ $team->name }} Root
                </a>
                @foreach ($breadcrumbs as $crumb)
                    <span class="text-slate-400">/</span>
                    <a
                        href="{{ route('teams.folder.index', ['team' => $team, 'folder' => $crumb->id]) }}"
                        class="hover:text-teal-700 {{ $currentFolder && $currentFolder->id === $crumb->id ? 'text-teal-700' : '' }}"
                    >
                        {{ $crumb->name }}
                    </a>
                @endforeach
            </nav>

            {{-- Upload File & Create Folder Forms --}}
            <div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-12">
                {{-- Upload File --}}
                <form
                    method="POST"
                    action="{{ route('teams.folder.files.store', $team) }}"
                    enctype="multipart/form-data"
                    class="rounded-xl border border-slate-200 bg-slate-50 p-4 lg:col-span-8"
                >
                    @csrf
                    <input type="hidden" name="folder_id" value="{{ $currentFolder?->id ?? '' }}">
                    <p class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-700">Upload File</p>

                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <input
                            type="file"
                            name="file"
                            required
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-2.5 file:rounded-md file:border-0 file:bg-teal-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-teal-700 hover:file:bg-teal-100 sm:col-span-2"
                        >
                        <input
                            type="text"
                            name="name"
                            maxlength="255"
                            placeholder="Display name (optional)"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                        >
                        <input
                            type="text"
                            name="note"
                            maxlength="255"
                            placeholder="Version note (optional)"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                        >
                    </div>
                    <div class="mt-3 flex items-center justify-between gap-2">
                        <span class="text-[11px] text-slate-500">Max 20 MB &middot; Starts at v1</span>
                        <button
                            type="submit"
                            class="rounded-lg bg-teal-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-teal-500 cursor-pointer"
                        >
                            Upload File
                        </button>
                    </div>
                </form>

                {{-- Create Folder --}}
                <form
                    method="POST"
                    action="{{ route('teams.folder.folders.store', $team) }}"
                    class="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50 p-4 lg:col-span-4"
                >
                    @csrf
                    <input type="hidden" name="parent_id" value="{{ $currentFolder?->id ?? '' }}">
                    <div>
                        <p class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-700">New Folder</p>
                        <input
                            type="text"
                            name="name"
                            required
                            maxlength="120"
                            placeholder="e.g., Design Assets"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-teal-600 focus:outline-none"
                        >
                    </div>
                    <div class="mt-3 flex justify-end">
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800 cursor-pointer"
                        >
                            + Create Folder
                        </button>
                    </div>
                </form>
            </div>
        </section>

        {{-- Folders Grid --}}
        @if ($folders->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="mb-4 text-sm font-bold uppercase tracking-wider text-slate-600">Folders ({{ $folders->count() }})</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($folders as $folder)
                        <div class="flex items-start justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-4 transition hover:border-teal-400">
                            <a href="{{ route('teams.folder.index', ['team' => $team, 'folder' => $folder->id]) }}" class="flex items-start gap-3 min-w-0 flex-1">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-slate-900">{{ $folder->name }}</p>
                                    <p class="mt-0.5 text-[11px] text-slate-500">
                                        {{ $folder->children_count }} {{ Str::plural('folder', $folder->children_count) }}
                                        &middot; {{ $folder->files_count }} {{ Str::plural('file', $folder->files_count) }}
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-slate-400">
                                        By {{ $folder->creator?->name }} &middot; {{ $folder->created_at?->format('M j, Y · g:i A') }}
                                    </p>
                                </div>
                            </a>

                            @if ((int) $folder->created_by === (int) $user->id || $team->isOwnedBy($user))
                                <form method="POST" action="{{ route('teams.folder.folders.destroy', ['team' => $team, 'folder' => $folder]) }}" onsubmit="return confirm('Delete this folder and all files inside it?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-[11px] font-semibold text-rose-500 hover:text-rose-700 cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Files Table --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="text-lg font-bold text-slate-900">Files ({{ $files->count() }})</h2>
            </div>

            @if ($files->isEmpty())
                <div class="flex min-h-[140px] flex-col items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                    <p class="text-sm font-semibold text-slate-600">No files in this folder yet</p>
                    <p class="mt-1 text-xs text-slate-500">Use the upload form above to share files with your team.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">File Name</th>
                                <th class="pb-3 pr-4">Version</th>
                                <th class="pb-3 pr-4">Uploaded By</th>
                                <th class="pb-3 pr-4">Date &amp; Time</th>
                                <th class="pb-3 pr-4">Size</th>
                                <th class="pb-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($files as $file)
                                @php
                                    $latest = $file->latestVersion;
                                @endphp
                                <tr>
                                    <td class="py-3 pr-4">
                                        <a href="{{ route('teams.folder.files.show', ['team' => $team, 'file' => $file]) }}" class="font-semibold text-slate-900 hover:text-teal-700">
                                            {{ $file->name }}
                                        </a>
                                        @if ($latest && $latest->original_name !== $file->name)
                                            <p class="text-[11px] text-slate-400">{{ $latest->original_name }}</p>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-700">
                                            v{{ $file->current_version }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 text-xs font-semibold text-slate-700">
                                        {{ $file->uploader?->name ?? 'Unknown' }}
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-slate-600">
                                        {{ ($latest?->created_at ?? $file->updated_at)?->format('M j, Y · g:i A') }}
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-slate-500">
                                        {{ $latest?->formattedSize() ?? '—' }}
                                    </td>
                                    <td class="py-3 text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <a
                                                href="{{ route('teams.folder.files.show', ['team' => $team, 'file' => $file]) }}"
                                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                            >
                                                Versions
                                            </a>
                                            @if ($latest)
                                                <a
                                                    href="{{ route('teams.folder.files.drive', ['team' => $team, 'file' => $file]) }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="rounded-md border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-100"
                                                >
                                                    Add to Google Drive
                                                </a>
                                                <a
                                                    href="{{ route('teams.folder.files.versions.download', ['team' => $team, 'file' => $file, 'version' => $latest, 'download' => 1]) }}"
                                                    class="rounded-md bg-teal-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-teal-500"
                                                >
                                                    Download
                                                </a>
                                            @endif
                                            @if ($file->canDelete($user))
                                                <form method="POST" action="{{ route('teams.folder.files.destroy', ['team' => $team, 'file' => $file]) }}" onsubmit="return confirm('Delete this file and all its versions?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="rounded-md border border-rose-200 bg-white px-2.5 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">
                                                        Delete
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
