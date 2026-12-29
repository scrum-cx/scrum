<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function fakePngUpload(string $name = 'avatar.png'): UploadedFile
    {
        // Minimal valid 1x1 PNG so the test does not depend on PHP GD extension
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    public function test_guests_cannot_access_profile_settings_or_avatars(): void
    {
        $user = User::factory()->member()->create();

        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->put(route('profile.update'), [])->assertRedirect(route('login'));
        $this->put(route('profile.password.update'), [])->assertRedirect(route('login'));
        $this->delete(route('profile.avatar.destroy'))->assertRedirect(route('login'));
        $this->get(route('users.avatar', $user))->assertRedirect(route('login'));
    }

    public function test_manager_and_member_can_update_name_email_and_avatar_with_privacy(): void
    {
        Storage::fake('local');

        $manager = User::factory()->manager()->create(['name' => 'Old Manager', 'email' => 'old.mgr@example.com']);
        $member = User::factory()->member()->create(['name' => 'Old Member', 'email' => 'old.mem@example.com']);
        $outsider = User::factory()->member()->create();

        $team = Team::create(['name' => 'Design Squad', 'created_by' => $manager->id]);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $manager->id, 'role' => 'Manager']);
        TeamMember::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Designer']);

        // Both roles see Profile Settings page and real link in navbar
        $this->actingAs($manager)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Profile Settings')
            ->assertSee('Manager Account')
            ->assertSee('Change Picture');

        $this->actingAs($member)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Profile Settings')
            ->assertSee('Member Account')
            ->assertSee('Change Picture');

        // Member updates name, email, and uploads picture
        $this->actingAs($member)
            ->put(route('profile.update'), [
                'name' => 'Alice Updated',
                'email' => 'Alice.New@Example.com',
                'avatar' => $this->fakePngUpload('alice.png'),
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status');

        $member->refresh();
        $this->assertSame('Alice Updated', $member->name);
        $this->assertSame('alice.new@example.com', $member->email);
        $this->assertNotNull($member->avatar_path);
        Storage::disk('local')->assertExists($member->avatar_path);

        // Self & teammate manager can view avatar; outsider is forbidden
        $this->actingAs($member)->get(route('users.avatar', $member))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($manager)->get(route('users.avatar', $member))
            ->assertOk();

        $this->actingAs($outsider)->get(route('users.avatar', $member))
            ->assertForbidden();

        // Avatar renders on navbar, Team Members, and Team Settings
        $this->actingAs($manager)->get(route('teams.members.index', $team))
            ->assertOk()
            ->assertSee(route('users.avatar', $member), false);

        $this->actingAs($manager)->get(route('teams.settings', $team))
            ->assertOk()
            ->assertSee(route('users.avatar', $member), false);

        // Replacing avatar deletes the old stored file
        $oldPath = $member->avatar_path;
        $this->actingAs($member)
            ->put(route('profile.update'), [
                'name' => 'Alice Updated',
                'email' => 'alice.new@example.com',
                'avatar' => $this->fakePngUpload('alice-v2.png'),
            ])
            ->assertRedirect(route('profile.edit'));

        $member->refresh();
        $this->assertNotSame($oldPath, $member->avatar_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($member->avatar_path);

        // Removing avatar deletes stored file and resets column
        $currentPath = $member->avatar_path;
        $this->actingAs($member)
            ->delete(route('profile.avatar.destroy'))
            ->assertRedirect(route('profile.edit'));

        $member->refresh();
        $this->assertNull($member->avatar_path);
        Storage::disk('local')->assertMissing($currentPath);
    }

    public function test_email_change_respects_dual_account_type_uniqueness(): void
    {
        $managerA = User::factory()->manager()->create(['email' => 'mgr.a@example.com']);
        $managerB = User::factory()->manager()->create(['email' => 'mgr.b@example.com']);
        $memberA = User::factory()->member()->create(['email' => 'shared@example.com']);

        // Manager can change email to match an existing Member account
        $this->actingAs($managerA)
            ->put(route('profile.update'), [
                'name' => $managerA->name,
                'email' => $memberA->email,
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame('shared@example.com', $managerA->fresh()->email);

        // Manager cannot change email to match another Manager account
        $this->actingAs($managerA)
            ->put(route('profile.update'), [
                'name' => $managerA->name,
                'email' => $managerB->email,
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame('shared@example.com', $managerA->fresh()->email);
    }

    public function test_svg_and_non_image_avatar_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->member()->create();

        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg><script>alert(1)</script></svg>');
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $svg,
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_password_change_requires_current_password_and_updates_hash(): void
    {
        $user = User::factory()->manager()->create(['password' => 'OldPass123!']);

        // Wrong current password rejected
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'WrongPass999!',
                'password' => 'NewPass456!',
                'password_confirmation' => 'NewPass456!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('OldPass123!', $user->fresh()->password));

        // Same password rejected
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'OldPass123!',
                'password' => 'OldPass123!',
                'password_confirmation' => 'OldPass123!',
            ])
            ->assertSessionHasErrors('password');

        // Valid change succeeds
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'OldPass123!',
                'password' => 'NewPass456!',
                'password_confirmation' => 'NewPass456!',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('password_status');

        $this->assertTrue(Hash::check('NewPass456!', $user->fresh()->password));
    }
}
