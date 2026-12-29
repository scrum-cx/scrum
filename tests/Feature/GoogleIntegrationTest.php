<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Team;
use App\Models\TeamFile;
use App\Models\TeamFileVersion;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoogleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function seedTeamWithFile(): array
    {
        Storage::fake('local');

        $manager = User::factory()->manager()->create(['name' => 'Manager Maya']);
        $member = User::factory()->member()->create(['name' => 'Alice Dev']);
        $outsider = User::factory()->member()->create();

        $team = Team::create(['name' => 'Google Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Developer']);

        $project = Project::create(['team_id' => $team->id, 'created_by' => $manager->id, 'name' => 'Cloud App']);
        $project->members()->attach([$manager->id, $member->id]);

        Storage::disk('local')->put('team-files/team-' . $team->id . '/spec.txt', 'Project spec contents');
        $file = TeamFile::create([
            'team_id' => $team->id,
            'name' => 'Spec.txt',
            'current_version' => 1,
            'uploaded_by' => $member->id,
            'created_by' => $member->id,
        ]);
        $version = TeamFileVersion::create([
            'team_file_id' => $file->id,
            'version_number' => 1,
            'storage_path' => 'team-files/team-' . $team->id . '/spec.txt',
            'original_name' => 'spec.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => 21,
            'note' => 'Initial',
            'uploaded_by' => $member->id,
        ]);

        return compact('manager', 'member', 'outsider', 'team', 'file', 'version');
    }

    public function test_unconfigured_google_oauth_shows_clear_error_and_buttons_render(): void
    {
        config()->set('services.google.client_id', '');
        config()->set('services.google.client_secret', '');

        ['manager' => $manager, 'member' => $member, 'team' => $team, 'file' => $file] = $this->seedTeamWithFile();

        $this->actingAs($manager)->get(route('teams.analytics.index', $team))->assertOk()->assertSee('Open in Google Sheets');
        $this->actingAs($member)->get(route('teams.analytics.index', $team))->assertOk()->assertSee('Open in Google Sheets');
        $this->actingAs($manager)->get(route('analytics.company'))->assertOk()->assertSee('Open in Google Sheets');
        $this->actingAs($member)->get(route('teams.folder.index', $team))->assertOk()->assertSee('Add to Google Drive');
        $this->actingAs($member)->get(route('teams.folder.files.show', ['team' => $team, 'file' => $file]))->assertOk()->assertSee('Add to Google Drive');

        $this->actingAs($manager)
            ->get(route('teams.analytics.export.sheets', $team))
            ->assertRedirect(route('teams.analytics.index', $team))
            ->assertSessionHasErrors('google');

        $this->actingAs($member)
            ->get(route('teams.folder.files.drive', ['team' => $team, 'file' => $file]))
            ->assertRedirect(route('teams.folder.files.show', ['team' => $team, 'file' => $file]))
            ->assertSessionHasErrors('google');
    }

    public function test_oauth_flow_creates_google_sheet_for_manager_company_and_member(): void
    {
        config()->set('services.google.client_id', 'test-client-id');
        config()->set('services.google.client_secret', 'test-client-secret');
        config()->set('services.google.redirect_uri', 'http://127.0.0.1:8000/integrations/google/callback');

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-access-token',
                'refresh_token' => 'fake-refresh-token',
                'expires_in' => 3600,
            ], 200),
            'sheets.googleapis.com/v4/spreadsheets' => Http::response([
                'spreadsheetId' => 'sheet_123',
                'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/sheet_123/edit',
            ], 200),
            'sheets.googleapis.com/v4/spreadsheets/sheet_123/values:batchUpdate' => Http::response([
                'totalUpdatedCells' => 25,
            ], 200),
        ]);

        ['manager' => $manager, 'member' => $member, 'outsider' => $outsider, 'team' => $team] = $this->seedTeamWithFile();

        // Outsider blocked
        $this->actingAs($outsider)->get(route('teams.analytics.export.sheets', $team))->assertForbidden();
        $this->actingAs($member)->get(route('analytics.company.export.sheets'))->assertForbidden();

        // First click redirects to Google OAuth with spreadsheets + drive.file scopes
        $oauthRedirect = $this->actingAs($manager)->get(route('teams.analytics.export.sheets', $team));
        $oauthRedirect->assertRedirect();
        $location = (string) $oauthRedirect->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString('spreadsheets', $location);
        $this->assertStringContainsString('drive.file', $location);

        $state = session('google_oauth_state');

        // Callback exchanges code & redirects straight to created Google Sheet
        $this->actingAs($manager)
            ->get(route('integrations.google.callback', ['state' => $state, 'code' => 'auth-code-123']))
            ->assertRedirect('https://docs.google.com/spreadsheets/d/sheet_123/edit');

        // Subsequent click for Company-Wide skips OAuth and creates sheet directly
        $this->actingAs($manager)
            ->get(route('analytics.company.export.sheets'))
            ->assertRedirect('https://docs.google.com/spreadsheets/d/sheet_123/edit');

        // Member export triggers member's own OAuth flow rather than reusing manager's token
        $memberAuth = $this->actingAs($member)->get(route('teams.analytics.export.sheets', $team));
        $memberAuth->assertRedirect();
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', (string) $memberAuth->headers->get('Location'));
        $memberState = session('google_oauth_state');
        $this->actingAs($member)
            ->get(route('integrations.google.callback', ['state' => $memberState, 'code' => 'member-code']))
            ->assertRedirect('https://docs.google.com/spreadsheets/d/sheet_123/edit');
    }

    public function test_add_file_to_google_drive_uploads_binary_and_redirects_to_drive_link(): void
    {
        config()->set('services.google.client_id', 'test-client-id');
        config()->set('services.google.client_secret', 'test-client-secret');
        config()->set('services.google.redirect_uri', 'http://127.0.0.1:8000/integrations/google/callback');

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-drive-token',
                'expires_in' => 3600,
            ], 200),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response([
                'id' => 'drv_999',
                'name' => 'spec.txt',
                'webViewLink' => 'https://drive.google.com/file/d/drv_999/view',
            ], 200),
        ]);

        ['member' => $member, 'outsider' => $outsider, 'team' => $team, 'file' => $file, 'version' => $version] = $this->seedTeamWithFile();

        $this->actingAs($outsider)->get(route('teams.folder.files.drive', ['team' => $team, 'file' => $file]))->assertForbidden();

        // Trigger Drive upload -> OAuth redirect
        $this->actingAs($member)->get(route('teams.folder.files.versions.drive', [
            'team' => $team,
            'file' => $file,
            'version' => $version,
        ]))->assertRedirect();

        $state = session('google_oauth_state');

        $this->actingAs($member)
            ->get(route('integrations.google.callback', ['state' => $state, 'code' => 'drive-code']))
            ->assertRedirect('https://drive.google.com/file/d/drv_999/view');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'upload/drive/v3/files')
            && str_contains($request->body(), 'Project spec contents'));
    }
}
