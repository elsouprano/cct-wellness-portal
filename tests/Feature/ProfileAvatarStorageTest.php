<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAvatarStorageTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Program $program;
    private User $student;
    private User $otherStudent;
    private User $admin;
    private User $counselor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create([
            'name' => 'School of Computer Studies',
            'abbreviation' => 'SCS',
        ]);

        $this->program = Program::create([
            'department_id' => $this->dept->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $this->dept->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->otherStudent = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-2',
            'year_level_confirmed' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function fakePngUpload(string $name = 'avatar.png'): UploadedFile
    {
        // Valid 1x1 transparent PNG so tests run cleanly even when local PHP CLI lacks ext-gd
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    private function validProfilePayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => $this->student->first_name,
            'last_name' => $this->student->last_name,
            'email' => $this->student->email,
            'contact_number' => '09171234567',
            'address_line1' => '123 Wellness St',
            'city' => 'Tagaytay',
            'province' => 'Cavite',
        ], $overrides);
    }

    public function test_default_public_disk_upload_and_missing_file_fallback(): void
    {
        Storage::fake('public');
        config()->set('filesystems.uploads_disk', 'public');

        $file = $this->fakePngUpload('avatar.png');

        $this->actingAs($this->student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $file,
            ]))
            ->assertRedirect(route('profile.edit'));

        $this->student->refresh();
        $path = $this->student->profile_picture_path;
        $this->assertNotNull($path);
        $this->assertStringStartsWith('profile-pictures/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString('/storage/profile-pictures/', $this->student->avatar_url);

        // Missing local file falls back to initials SVG data URI
        Storage::disk('public')->delete($path);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $this->student->avatar_url);
    }

    public function test_r2_uploads_disk_stores_private_object_and_delivers_via_authenticated_route(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $file = $this->fakePngUpload('avatar.png');

        $this->actingAs($this->student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $file,
            ]))
            ->assertRedirect(route('profile.edit'));

        $this->student->refresh();
        $path = $this->student->profile_picture_path;
        $this->assertNotNull($path);
        Storage::disk('r2_uploads')->assertExists($path);

        // Avatar URL uses same-origin authenticated route with deterministic version hash, not public object URL
        $expectedUrl = route('avatars.show', [
            'user' => $this->student,
            'v' => substr(sha1($path), 0, 12),
        ]);
        $this->assertSame($expectedUrl, $this->student->avatar_url);

        // Guest cannot access avatar route
        auth()->logout();
        $this->get($expectedUrl)->assertRedirect(route('login'));

        // Unrelated student is forbidden
        $this->actingAs($this->otherStudent)->get($expectedUrl)->assertForbidden();

        // Owner, assigned counselor, and admin can access image
        $this->actingAs($this->student)
            ->get($expectedUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->counselor)
            ->get($expectedUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->admin)
            ->get($expectedUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Missing remote object falls back cleanly to initials SVG
        Storage::disk('r2_uploads')->delete($path);
        $this->actingAs($this->student)
            ->get($expectedUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_replacing_avatar_deletes_old_object_after_save(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $firstFile = $this->fakePngUpload('first.png');
        $this->actingAs($this->student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $firstFile,
            ]))
            ->assertRedirect(route('profile.edit'));

        $oldPath = $this->student->fresh()->profile_picture_path;
        Storage::disk('r2_uploads')->assertExists($oldPath);

        // Ensure timestamp differs so filename differs
        $this->travel(2)->seconds();

        $secondFile = $this->fakePngUpload('second.png');
        $this->actingAs($this->student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $secondFile,
            ]))
            ->assertRedirect(route('profile.edit'));

        $newPath = $this->student->fresh()->profile_picture_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('r2_uploads')->assertExists($newPath);
        Storage::disk('r2_uploads')->assertMissing($oldPath);
    }

    public function test_database_save_failure_cleans_up_new_upload_and_preserves_old_object(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $oldPath = 'profile-pictures/profile_' . $this->student->id . '_1000.jpg';
        Storage::disk('r2_uploads')->put($oldPath, 'old-image-bytes');
        $this->student->update(['profile_picture_path' => $oldPath]);

        User::saving(function () {
            throw new \RuntimeException('Simulated DB failure');
        });

        try {
            $file = $this->fakePngUpload('new.png');
            $response = $this->actingAs($this->student)
                ->from(route('profile.edit'))
                ->patch(route('profile.update'), $this->validProfilePayload([
                    'profile_picture' => $file,
                ]));
            $response->assertStatus(500);
        } finally {
            User::flushEventListeners();
        }

        // Old reference & old object remain intact; no orphaned new object remains
        $this->assertSame($oldPath, $this->student->fresh()->profile_picture_path);
        Storage::disk('r2_uploads')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('r2_uploads')->allFiles('profile-pictures'));
    }

    public function test_account_deletion_removes_avatar_from_configured_uploads_disk(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $path = 'profile-pictures/profile_' . $this->student->id . '_2000.jpg';
        Storage::disk('r2_uploads')->put($path, 'avatar-bytes');
        $this->student->update(['profile_picture_path' => $path]);

        $this->actingAs($this->student)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertRedirect('/');

        Storage::disk('r2_uploads')->assertMissing($path);
    }

    public function test_avatar_url_is_stable_when_unchanged_and_changes_immediately_on_replacement(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $this->actingAs($this->student)
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $this->fakePngUpload('first.png'),
            ]))
            ->assertRedirect(route('profile.edit'));

        $this->student->refresh();
        $firstUrl = $this->student->avatar_url;
        $this->assertStringContainsString('?v=', $firstUrl);

        // Repeated rendering of unchanged avatar produces identical URL
        $this->assertSame($firstUrl, $this->student->fresh()->avatar_url);

        // Replacing within the same second still produces a new path and new cache-busted URL immediately
        $this->actingAs($this->student)
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $this->fakePngUpload('second.png'),
            ]))
            ->assertRedirect(route('profile.edit'));

        $this->student->refresh();
        $secondUrl = $this->student->avatar_url;
        $this->assertNotSame($firstUrl, $secondUrl);
        $this->assertStringContainsString('?v=', $secondUrl);
    }

    public function test_avatar_deletion_failure_is_logged_without_breaking_account_deletion_or_replacement(): void
    {
        Log::spy();
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $oldPath = 'profile-pictures/profile_' . $this->student->id . '_fail.png';
        $this->student->update(['profile_picture_path' => $oldPath]);

        $failingDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $failingDisk->shouldReceive('put')->andReturn(true);
        $failingDisk->shouldReceive('delete')->with($oldPath)->andThrow(new \RuntimeException('R2 delete timeout'));
        Storage::shouldReceive('disk')->with('r2_uploads')->andReturn($failingDisk);

        // Replacement still succeeds and logs warning for failed old-object delete
        $this->actingAs($this->student)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $this->fakePngUpload('replacement.png'),
            ]))
            ->assertRedirect(route('profile.edit'));

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($oldPath) {
            return str_contains($message, 'replaced profile picture')
                && ($context['disk'] ?? null) === 'r2_uploads'
                && ($context['path'] ?? null) === $oldPath
                && ($context['user_id'] ?? null) === $this->student->id;
        })->once();

        // Account deletion still deletes DB record and logs warning if storage delete fails
        $newPath = $this->student->fresh()->profile_picture_path;
        $failingDisk->shouldReceive('delete')->with($newPath)->andReturn(false);

        $this->actingAs($this->student)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertDatabaseMissing('users', ['id' => $this->student->id]);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($newPath) {
            return str_contains($message, 'account deletion')
                && ($context['disk'] ?? null) === 'r2_uploads'
                && ($context['path'] ?? null) === $newPath;
        })->once();
    }

    public function test_avatar_cross_disk_fallback_supports_both_directions_and_primary_outage(): void
    {
        // Direction 1: public -> r2_uploads (primary = r2_uploads, fallback = public)
        Storage::fake('public');
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');
        config()->set('filesystems.uploads_fallback_disk', null);

        $legacyPath = 'profile-pictures/profile_' . $this->student->id . '_legacy.png';
        Storage::disk('public')->put($legacyPath, 'legacy-public-avatar');
        $this->student->update(['profile_picture_path' => $legacyPath]);

        // Served via fallback without copying/moving/deleting from public
        $this->actingAs($this->student)
            ->get($this->student->avatar_url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        Storage::disk('public')->assertExists($legacyPath);
        Storage::disk('r2_uploads')->assertMissing($legacyPath);

        // New upload goes strictly to configured primary disk (r2_uploads)
        $this->actingAs($this->student)
            ->patch(route('profile.update'), $this->validProfilePayload([
                'profile_picture' => $this->fakePngUpload('primary.png'),
            ]))
            ->assertRedirect(route('profile.edit'));
        $primaryPath = $this->student->fresh()->profile_picture_path;
        Storage::disk('r2_uploads')->assertExists($primaryPath);
        Storage::disk('public')->assertMissing($primaryPath);

        // Direction 2: r2_uploads -> public rollback (primary = public, fallback = r2_uploads)
        config()->set('filesystems.uploads_disk', 'public');
        $r2Url = $this->student->fresh()->avatar_url;
        $this->assertStringContainsString('/avatars/' . $this->student->id, $r2Url);

        $this->actingAs($this->student)
            ->get($r2Url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        Storage::disk('r2_uploads')->assertExists($primaryPath);
        Storage::disk('public')->assertMissing($primaryPath);

        // Missing on both disks returns initials SVG fallback
        $this->student->update(['profile_picture_path' => 'profile-pictures/missing_both.png']);
        $this->actingAs($this->student)
            ->get(route('avatars.show', $this->student))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        // Primary disk outage safely falls back to alternate disk
        Log::spy();
        config()->set('filesystems.uploads_disk', 'r2_uploads');
        $this->student->update(['profile_picture_path' => $legacyPath]);

        $publicDisk = Storage::disk('public');
        $outageDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $outageDisk->shouldReceive('get')->with($legacyPath)->andThrow(new \RuntimeException('R2 outage'));
        Storage::shouldReceive('disk')->with('r2_uploads')->andReturn($outageDisk);
        Storage::shouldReceive('disk')->with('public')->andReturn($publicDisk);

        $this->actingAs($this->student)
            ->get($this->student->fresh()->avatar_url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }
}
