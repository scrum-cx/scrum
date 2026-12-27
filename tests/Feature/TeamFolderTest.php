<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamFile;
use App\Models\TeamFolder;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamFolderTest extends TestCase
{
    use RefreshDatabase;

    private function seedTeam(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Max']);
        $alice = User::factory()->member()->create(['name' => 'Alice Dev']);
        $bob = User::factory()->member()->create(['name' => 'Bob Designer']);
        $outsider = User::factory()->member()->create(['name' => 'Outsider Eve']);

        $team = Team::create(['name' => 'Files Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $alice->id, 'role' => 'Developer']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $bob->id, 'role' => 'Designer']);

        return compact('manager', 'alice', 'bob', 'outsider', 'team');
    }

    public function test_members_can_create_folders_upload_files_push_versions_and_restore(): void
    {
        Storage::fake('local');
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedTeam();

        // Both Manager and Member Teams pages link to Team Folder
        $this->actingAs($manager)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.folder.index', $team));
        $this->actingAs($alice)->get(route('teams.show', $team))->assertOk()->assertSee(route('teams.folder.index', $team));

        // Alice creates a folder
        $this->actingAs($alice)
            ->post(route('teams.folder.folders.store', $team), ['name' => 'Specs'])
            ->assertRedirect();

        $folder = TeamFolder::firstOrFail();

        // Alice uploads v1 PDF inside Specs folder
        $this->actingAs($alice)
            ->post(route('teams.folder.files.store', $team), [
                'folder_id' => $folder->id,
                'name' => 'SRS Document',
                'note' => 'First draft',
                'file' => UploadedFile::fake()->create('srs-v1.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect(route('teams.folder.index', ['team' => $team, 'folder' => $folder->id]));

        $file = TeamFile::with('versions')->firstOrFail();
        $this->assertSame(1, $file->current_version);
        $this->assertSame($alice->id, $file->uploaded_by);
        $v1 = $file->versions->first();
        Storage::disk('local')->assertExists($v1->storage_path);

        // Bob sees file, uploader name, and v1 badge inside Specs folder
        $this->actingAs($bob)
            ->get(route('teams.folder.index', ['team' => $team, 'folder' => $folder->id]))
            ->assertOk()
            ->assertSee('SRS Document')
            ->assertSee('Alice Dev')
            ->assertSee('v1');

        // Bob uploads v2
        $this->actingAs($bob)
            ->post(route('teams.folder.files.versions.store', ['team' => $team, 'file' => $file]), [
                'note' => 'Updated ER diagram',
                'file' => UploadedFile::fake()->create('srs-v2.pdf', 60, 'application/pdf'),
            ])
            ->assertRedirect(route('teams.folder.files.show', ['team' => $team, 'file' => $file]));

        $file->refresh();
        $this->assertSame(2, $file->current_version);
        $this->assertSame($bob->id, $file->uploaded_by);

        // Download v1 and v2
        $this->actingAs($manager)
            ->get(route('teams.folder.files.versions.download', ['team' => $team, 'file' => $file, 'version' => $v1, 'download' => 1]))
            ->assertOk();

        // Restore v1 creates immutable v3
        $this->actingAs($alice)
            ->post(route('teams.folder.files.versions.restore', ['team' => $team, 'file' => $file, 'version' => $v1]))
            ->assertRedirect(route('teams.folder.files.show', ['team' => $team, 'file' => $file]));

        $file->refresh()->load('versions');
        $this->assertSame(3, $file->current_version);
        $this->assertSame(3, $file->versions->count());
        $this->assertSame('Restored from v1', $file->versions->firstWhere('version_number', 3)->note);

        // Version history page renders all versions with uploaders
        $this->actingAs($bob)
            ->get(route('teams.folder.files.show', ['team' => $team, 'file' => $file]))
            ->assertOk()
            ->assertSee('v3')
            ->assertSee('v2')
            ->assertSee('v1')
            ->assertSee('Restored from v1')
            ->assertSee('Updated ER diagram')
            ->assertSee('Alice Dev')
            ->assertSee('Bob Designer');
    }

    public function test_executable_uploads_are_rejected_and_access_control_is_enforced(): void
    {
        Storage::fake('local');
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'outsider' => $outsider, 'team' => $team] = $this->seedTeam();

        $this->actingAs($alice)
            ->post(route('teams.folder.files.store', $team), [
                'file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($alice)
            ->post(route('teams.folder.folders.store', $team), ['name' => 'Private Specs'])
            ->assertRedirect();

        $folder = TeamFolder::firstOrFail();

        $this->actingAs($alice)
            ->post(route('teams.folder.files.store', $team), [
                'folder_id' => $folder->id,
                'file' => UploadedFile::fake()->create('notes.txt', 5, 'text/plain'),
            ])
            ->assertRedirect();

        $file = TeamFile::with('versions')->firstOrFail();
        $version = $file->versions->first();

        // Outsider blocked everywhere
        $this->actingAs($outsider)->get(route('teams.folder.index', $team))->assertForbidden();
        $this->actingAs($outsider)->get(route('teams.folder.files.show', ['team' => $team, 'file' => $file]))->assertForbidden();
        $this->actingAs($outsider)->get(route('teams.folder.files.versions.download', ['team' => $team, 'file' => $file, 'version' => $version]))->assertForbidden();

        // Bob (not creator/owner) cannot delete Alice's file or folder
        $this->actingAs($bob)->delete(route('teams.folder.files.destroy', ['team' => $team, 'file' => $file]))->assertForbidden();
        $this->actingAs($bob)->delete(route('teams.folder.folders.destroy', ['team' => $team, 'folder' => $folder]))->assertForbidden();

        // Manager (owner) can delete folder and cleans up stored file binaries
        $this->actingAs($manager)
            ->delete(route('teams.folder.folders.destroy', ['team' => $team, 'folder' => $folder]))
            ->assertRedirect(route('teams.folder.index', $team));

        $this->assertDatabaseMissing('team_folders', ['id' => $folder->id]);
        $this->assertDatabaseMissing('team_files', ['id' => $file->id]);
        Storage::disk('local')->assertMissing($version->storage_path);
    }
}
