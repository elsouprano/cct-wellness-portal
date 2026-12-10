<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnnouncementAttachmentStorageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $counselor;
    private User $student;
    private User $unverifiedStudent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->unverifiedStudent = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'is_active' => true,
            'email_verified_at' => null,
        ]);
    }

    public function test_local_public_disk_attachment_upload_and_authenticated_download(): void
    {
        Storage::fake('public');
        config()->set('filesystems.uploads_disk', 'public');

        $pdf = UploadedFile::fake()->create('memo.pdf', 100, 'application/pdf');

        $this->actingAs($this->admin)
            ->post(route('announcements.store'), [
                'title' => 'Guidance Memo',
                'body' => '<p>Please read the attached memo.</p>',
                'status' => 'publish_now',
                'attachment' => $pdf,
            ])
            ->assertRedirect(route('announcements.index'));

        $announcement = Announcement::firstOrFail();
        $this->assertNotNull($announcement->attachment_path);
        $this->assertStringStartsWith('announcements/', $announcement->attachment_path);
        $this->assertSame('memo.pdf', $announcement->attachment_original_name);
        Storage::disk('public')->assertExists($announcement->attachment_path);

        $downloadUrl = route('announcements.attachment', $announcement);

        // Show page uses authenticated attachment route instead of direct Storage::url()
        $this->actingAs($this->student)
            ->get(route('announcements.show', $announcement))
            ->assertOk()
            ->assertSee($downloadUrl, false);

        // Verified student can download with safe headers
        $download = $this->actingAs($this->student)->get($downloadUrl);
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/pdf');
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment;', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('memo.pdf', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_r2_uploads_disk_stores_private_attachment_and_enforces_auth_and_visibility(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $pdf = UploadedFile::fake()->create('schedule.pdf', 120, 'application/pdf');

        // Draft announcement
        $this->actingAs($this->counselor)
            ->post(route('announcements.store'), [
                'title' => 'Draft Notice',
                'body' => '<p>Internal draft.</p>',
                'status' => 'draft',
                'attachment' => $pdf,
            ])
            ->assertRedirect(route('announcements.index'));

        $draft = Announcement::firstOrFail();
        Storage::disk('r2_uploads')->assertExists($draft->attachment_path);
        $draftUrl = route('announcements.attachment', $draft);

        // Guest & unverified student blocked
        auth()->logout();
        $this->get($draftUrl)->assertRedirect(route('login'));
        $this->actingAs($this->unverifiedStudent)->get($draftUrl)->assertRedirect(route('verification.notice'));

        // Student denied access to draft announcement attachment
        $this->actingAs($this->student)->get($draftUrl)->assertForbidden();

        // Staff (counselor & admin) can download draft attachment
        $this->actingAs($this->counselor)->get($draftUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->admin)->get($draftUrl)->assertOk();

        // Future-scheduled announcement also denied to students
        $draft->update(['published_at' => now()->addDays(2)]);
        $this->actingAs($this->student)->get($draftUrl)->assertForbidden();

        // Once published, student can download
        $draft->update(['published_at' => now()->subMinute()]);
        $this->actingAs($this->student)->get($draftUrl)->assertOk();
    }

    public function test_path_traversal_and_missing_attachment_return_404(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $announcement = Announcement::create([
            'user_id' => $this->admin->id,
            'title' => 'Published',
            'body' => '<p>Body</p>',
            'published_at' => now()->subMinute(),
            'attachment_path' => '../secret.pdf',
            'attachment_original_name' => 'secret.pdf',
        ]);

        // Traversal path rejected
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $announcement) . '?path=announcements/other.pdf')
            ->assertNotFound();

        // Missing object in storage returns 404
        $announcement->update(['attachment_path' => 'announcements/missing.pdf']);
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $announcement))
            ->assertNotFound();
    }

    public function test_replacing_and_deleting_attachment_handles_storage_and_db_failure_safely(): void
    {
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $oldPdf = UploadedFile::fake()->create('old.pdf', 80, 'application/pdf');
        $this->actingAs($this->admin)
            ->post(route('announcements.store'), [
                'title' => 'Replace Test',
                'body' => '<p>Initial body</p>',
                'status' => 'draft',
                'attachment' => $oldPdf,
            ])
            ->assertRedirect();

        $announcement = Announcement::firstOrFail();
        $oldPath = $announcement->attachment_path;
        Storage::disk('r2_uploads')->assertExists($oldPath);

        // Simulate DB failure on replacement: new upload cleaned up, old preserved
        Announcement::saving(function () {
            throw new \RuntimeException('Simulated DB error');
        });

        try {
            $failedPdf = UploadedFile::fake()->create('failed.pdf', 80, 'application/pdf');
            $this->actingAs($this->admin)
                ->put(route('announcements.update', $announcement), [
                    'title' => 'Replace Test',
                    'body' => '<p>Updated body</p>',
                    'status' => 'draft',
                    'attachment' => $failedPdf,
                ])
                ->assertStatus(500);
        } finally {
            Announcement::flushEventListeners();
        }

        $this->assertSame($oldPath, $announcement->fresh()->attachment_path);
        Storage::disk('r2_uploads')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('r2_uploads')->allFiles('announcements'));

        // Successful replacement deletes old object and keeps new object
        $newPdf = UploadedFile::fake()->create('new.pdf', 90, 'application/pdf');
        $this->actingAs($this->admin)
            ->put(route('announcements.update', $announcement), [
                'title' => 'Replace Test',
                'body' => '<p>Updated body</p>',
                'status' => 'draft',
                'attachment' => $newPdf,
            ])
            ->assertRedirect(route('announcements.index'));

        $newPath = $announcement->fresh()->attachment_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('r2_uploads')->assertExists($newPath);
        Storage::disk('r2_uploads')->assertMissing($oldPath);

        // Deleting draft announcement deletes stored attachment
        $this->actingAs($this->admin)
            ->delete(route('announcements.destroy', $announcement), [
                'confirm_password' => 'password',
            ])
            ->assertRedirect(route('announcements.index'));

        Storage::disk('r2_uploads')->assertMissing($newPath);
    }

    public function test_attachment_deletion_failure_is_logged_without_breaking_announcement_deletion_or_replacement(): void
    {
        Log::spy();
        config()->set('filesystems.uploads_disk', 'r2_uploads');

        $oldPath = 'announcements/fail-delete.pdf';
        $announcement = Announcement::create([
            'user_id' => $this->admin->id,
            'title' => 'Log Delete Failure',
            'body' => '<p>Body</p>',
            'published_at' => null,
            'attachment_path' => $oldPath,
            'attachment_original_name' => 'fail-delete.pdf',
        ]);

        $failingDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $failingDisk->shouldReceive('putFileAs')->andReturn('announcements/new-uploaded.pdf');
        $failingDisk->shouldReceive('delete')->with($oldPath)->andThrow(new \RuntimeException('R2 delete failed'));
        Storage::shouldReceive('disk')->with('r2_uploads')->andReturn($failingDisk);

        // Replacing attachment still updates DB and logs warning
        $this->actingAs($this->admin)
            ->put(route('announcements.update', $announcement), [
                'title' => 'Log Delete Failure',
                'body' => '<p>Updated</p>',
                'status' => 'draft',
                'attachment' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect(route('announcements.index'));

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($oldPath, $announcement) {
            return str_contains($message, 'replaced or removed announcement attachment')
                && ($context['disk'] ?? null) === 'r2_uploads'
                && ($context['path'] ?? null) === $oldPath
                && ($context['announcement_id'] ?? null) === $announcement->id;
        })->once();

        // Deleting announcement still deletes DB record and logs warning when delete returns false
        $newPath = $announcement->fresh()->attachment_path;
        $failingDisk->shouldReceive('delete')->with($newPath)->andReturn(false);

        $this->actingAs($this->admin)
            ->delete(route('announcements.destroy', $announcement), [
                'confirm_password' => 'password',
            ])
            ->assertRedirect(route('announcements.index'));

        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($newPath, $announcement) {
            return str_contains($message, 'after announcement deletion')
                && ($context['disk'] ?? null) === 'r2_uploads'
                && ($context['path'] ?? null) === $newPath
                && ($context['announcement_id'] ?? null) === $announcement->id;
        })->once();
    }

    public function test_attachment_cross_disk_fallback_supports_both_directions_and_outage_without_bypassing_auth(): void
    {
        // Direction 1: public -> r2_uploads (primary = r2_uploads, fallback = public)
        Storage::fake('public');
        Storage::fake('r2_uploads');
        config()->set('filesystems.uploads_disk', 'r2_uploads');
        config()->set('filesystems.uploads_fallback_disk', null);

        $legacyPath = 'announcements/legacy-memo.pdf';
        Storage::disk('public')->put($legacyPath, '%PDF-1.4 legacy');

        $draftAnnouncement = Announcement::create([
            'user_id' => $this->counselor->id,
            'title' => 'Legacy Draft',
            'body' => '<p>Draft</p>',
            'published_at' => null,
            'attachment_path' => $legacyPath,
            'attachment_original_name' => 'legacy-memo.pdf',
        ]);

        // Fallback never bypasses visibility/authorization rules
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $draftAnnouncement))
            ->assertForbidden();

        // Published announcement reads from fallback disk without copying/moving/deleting
        $draftAnnouncement->update(['published_at' => now()->subMinute()]);
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $draftAnnouncement))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        Storage::disk('public')->assertExists($legacyPath);
        Storage::disk('r2_uploads')->assertMissing($legacyPath);

        // New upload goes strictly to configured primary disk (r2_uploads)
        $this->actingAs($this->admin)
            ->post(route('announcements.store'), [
                'title' => 'Primary R2 Notice',
                'body' => '<p>Body</p>',
                'status' => 'publish_now',
                'attachment' => UploadedFile::fake()->create('primary.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect(route('announcements.index'));

        $r2Announcement = Announcement::where('title', 'Primary R2 Notice')->firstOrFail();
        Storage::disk('r2_uploads')->assertExists($r2Announcement->attachment_path);
        Storage::disk('public')->assertMissing($r2Announcement->attachment_path);

        // Direction 2: r2_uploads -> public rollback (primary = public, fallback = r2_uploads)
        config()->set('filesystems.uploads_disk', 'public');
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $r2Announcement))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        Storage::disk('r2_uploads')->assertExists($r2Announcement->attachment_path);
        Storage::disk('public')->assertMissing($r2Announcement->attachment_path);

        // Missing on both disks returns 404
        $r2Announcement->update(['attachment_path' => 'announcements/missing-both.pdf']);
        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $r2Announcement))
            ->assertNotFound();

        // Primary disk outage safely falls back to alternate disk
        Log::spy();
        config()->set('filesystems.uploads_disk', 'r2_uploads');
        $publicDisk = Storage::disk('public');
        $outageDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $outageDisk->shouldReceive('readStream')->with($legacyPath)->andThrow(new \RuntimeException('R2 stream outage'));
        Storage::shouldReceive('disk')->with('r2_uploads')->andReturn($outageDisk);
        Storage::shouldReceive('disk')->with('public')->andReturn($publicDisk);

        $this->actingAs($this->student)
            ->get(route('announcements.attachment', $draftAnnouncement))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
