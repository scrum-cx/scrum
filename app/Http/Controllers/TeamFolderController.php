<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\TeamFile;
use App\Models\TeamFileVersion;
use App\Models\TeamFolder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TeamFolderController extends Controller
{
    private const BLOCKED_EXTENSIONS = [
        'exe', 'bat', 'cmd', 'com', 'msi', 'ps1', 'vbs', 'sh', 'dll', 'php', 'phtml', 'phar', 'scr', 'hta',
    ];

    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        session(['active_team_id' => $team->id]);

        $currentFolder = null;
        $folderId = $request->query('folder');
        if ($folderId !== null && $folderId !== '') {
            $currentFolder = TeamFolder::where('id', (int) $folderId)
                ->where('team_id', $team->id)
                ->first();
            abort_unless($currentFolder !== null, 404);
        }

        $folders = TeamFolder::where('team_id', $team->id)
            ->where('parent_id', $currentFolder?->id)
            ->with(['creator:id,name'])
            ->withCount(['children', 'files'])
            ->orderBy('name')
            ->get();

        $files = TeamFile::where('team_id', $team->id)
            ->where('folder_id', $currentFolder?->id)
            ->with(['uploader:id,name', 'latestVersion', 'team'])
            ->latest('updated_at')
            ->get();

        $breadcrumbs = $currentFolder ? $currentFolder->breadcrumbs() : collect();

        return view('folder.index', [
            'user' => $user,
            'team' => $team,
            'currentFolder' => $currentFolder,
            'breadcrumbs' => $breadcrumbs,
            'folders' => $folders,
            'files' => $files,
        ]);
    }

    public function storeFolder(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('team_folders', 'id')->where(fn ($q) => $q->where('team_id', $team->id)),
            ],
        ]);

        $folder = TeamFolder::create([
            'team_id' => $team->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => trim($validated['name']),
            'created_by' => $user->id,
        ]);

        return redirect()
            ->route('teams.folder.index', array_filter([
                'team' => $team,
                'folder' => $folder->parent_id,
            ]))
            ->with('status', "Folder \"{$folder->name}\" created.");
    }

    public function destroyFolder(Request $request, Team $team, TeamFolder $folder): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $folder->team_id === (int) $team->id, 404);

        $canDelete = (int) $folder->created_by === (int) $user->id || $team->isOwnedBy($user);
        abort_unless($canDelete, 403);

        $parentId = $folder->parent_id;
        $folderName = $folder->name;
        $storagePaths = $folder->allDescendantStoragePaths();

        $folder->delete();

        foreach ($storagePaths as $path) {
            Storage::disk('local')->delete($path);
        }

        return redirect()
            ->route('teams.folder.index', array_filter([
                'team' => $team,
                'folder' => $parentId,
            ]))
            ->with('status', "Folder \"{$folderName}\" deleted.");
    }

    public function storeFile(Request $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);

        $validated = $request->validate([
            'file' => $this->fileValidationRules(),
            'name' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'folder_id' => [
                'nullable',
                'integer',
                Rule::exists('team_folders', 'id')->where(fn ($q) => $q->where('team_id', $team->id)),
            ],
        ]);

        $uploadedFile = $request->file('file');
        $displayName = isset($validated['name']) && trim($validated['name']) !== ''
            ? trim($validated['name'])
            : $uploadedFile->getClientOriginalName();

        $storagePath = $uploadedFile->store("team-files/team-{$team->id}", 'local');

        $teamFile = DB::transaction(function () use ($team, $user, $validated, $uploadedFile, $displayName, $storagePath): TeamFile {
            $file = TeamFile::create([
                'team_id' => $team->id,
                'folder_id' => $validated['folder_id'] ?? null,
                'name' => $displayName,
                'current_version' => 1,
                'uploaded_by' => $user->id,
                'created_by' => $user->id,
            ]);

            TeamFileVersion::create([
                'team_file_id' => $file->id,
                'version_number' => 1,
                'storage_path' => $storagePath,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'mime_type' => $uploadedFile->getMimeType(),
                'size_bytes' => $uploadedFile->getSize(),
                'note' => isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : 'Initial upload',
                'uploaded_by' => $user->id,
            ]);

            return $file;
        });

        return redirect()
            ->route('teams.folder.index', array_filter([
                'team' => $team,
                'folder' => $teamFile->folder_id,
            ]))
            ->with('status', "Uploaded \"{$teamFile->name}\" (v1).");
    }

    public function showFile(Request $request, Team $team, TeamFile $file): View
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id, 404);

        $file->load(['team', 'folder', 'uploader:id,name', 'creator:id,name', 'versions.uploader:id,name']);

        return view('folder.show', [
            'user' => $user,
            'team' => $team,
            'file' => $file,
            'backUrl' => route('teams.folder.index', array_filter([
                'team' => $team,
                'folder' => $file->folder_id,
            ])),
        ]);
    }

    public function storeVersion(Request $request, Team $team, TeamFile $file): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id, 404);

        $validated = $request->validate([
            'file' => $this->fileValidationRules(),
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $uploadedFile = $request->file('file');
        $storagePath = $uploadedFile->store("team-files/team-{$team->id}", 'local');

        $nextVersion = DB::transaction(function () use ($file, $user, $validated, $uploadedFile, $storagePath): int {
            $nextNumber = ((int) $file->versions()->max('version_number')) + 1;

            TeamFileVersion::create([
                'team_file_id' => $file->id,
                'version_number' => $nextNumber,
                'storage_path' => $storagePath,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'mime_type' => $uploadedFile->getMimeType(),
                'size_bytes' => $uploadedFile->getSize(),
                'note' => isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : null,
                'uploaded_by' => $user->id,
            ]);

            $file->update([
                'current_version' => $nextNumber,
                'uploaded_by' => $user->id,
            ]);

            return $nextNumber;
        });

        return redirect()
            ->route('teams.folder.files.show', ['team' => $team, 'file' => $file])
            ->with('status', "Uploaded version v{$nextVersion} of \"{$file->name}\".");
    }

    public function restoreVersion(Request $request, Team $team, TeamFile $file, TeamFileVersion $version): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id && (int) $version->team_file_id === (int) $file->id, 404);
        abort_unless(Storage::disk('local')->exists($version->storage_path), 404);

        $extension = pathinfo($version->storage_path, PATHINFO_EXTENSION);
        $newPath = "team-files/team-{$team->id}/" . Str::random(40) . ($extension ? '.' . $extension : '');
        Storage::disk('local')->copy($version->storage_path, $newPath);

        $nextVersion = DB::transaction(function () use ($file, $version, $user, $newPath): int {
            $nextNumber = ((int) $file->versions()->max('version_number')) + 1;

            TeamFileVersion::create([
                'team_file_id' => $file->id,
                'version_number' => $nextNumber,
                'storage_path' => $newPath,
                'original_name' => $version->original_name,
                'mime_type' => $version->mime_type,
                'size_bytes' => $version->size_bytes,
                'note' => "Restored from v{$version->version_number}",
                'uploaded_by' => $user->id,
            ]);

            $file->update([
                'current_version' => $nextNumber,
                'uploaded_by' => $user->id,
            ]);

            return $nextNumber;
        });

        return redirect()
            ->route('teams.folder.files.show', ['team' => $team, 'file' => $file])
            ->with('status', "Restored v{$version->version_number} as new latest version v{$nextVersion}.");
    }

    public function downloadVersion(Request $request, Team $team, TeamFile $file, TeamFileVersion $version): Response
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id && (int) $version->team_file_id === (int) $file->id, 404);
        abort_unless(Storage::disk('local')->exists($version->storage_path), 404);

        if ($request->boolean('download') || ! $version->isInlinePreviewable()) {
            return Storage::disk('local')->download($version->storage_path, $version->original_name);
        }

        return Storage::disk('local')->response(
            $version->storage_path,
            $version->original_name,
            ['Content-Type' => $version->mime_type ?: 'application/octet-stream']
        );
    }

    public function destroyFile(Request $request, Team $team, TeamFile $file): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeTeamAccess($user, $team);
        abort_unless((int) $file->team_id === (int) $team->id, 404);
        $file->load('team', 'versions');
        abort_unless($file->canDelete($user), 403);

        $folderId = $file->folder_id;
        $fileName = $file->name;
        $paths = $file->versions->pluck('storage_path')->all();

        $file->delete();

        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }

        return redirect()
            ->route('teams.folder.index', array_filter([
                'team' => $team,
                'folder' => $folderId,
            ]))
            ->with('status', "File \"{$fileName}\" and all its versions deleted.");
    }

    /**
     * Allow any file type except dangerous executables/server scripts.
     *
     * @return array<int, mixed>
     */
    private function fileValidationRules(): array
    {
        return [
            'required',
            'file',
            'max:20480',
            function (string $attribute, mixed $value, \Closure $fail): void {
                $extension = strtolower((string) $value->getClientOriginalExtension());
                if ($extension !== '' && in_array($extension, self::BLOCKED_EXTENSIONS, true)) {
                    $fail("Executable or script files (.{$extension}) are not allowed for security reasons.");
                }
            },
        ];
    }

    private function authorizeTeamAccess(User $user, Team $team): void
    {
        if ($user->isManager()) {
            abort_unless($team->isOwnedBy($user), 403);

            return;
        }

        abort_unless($team->hasMember($user), 403);
    }
}
