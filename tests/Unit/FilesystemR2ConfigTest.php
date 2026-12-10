<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Tests\TestCase;

class FilesystemR2ConfigTest extends TestCase
{
    public function test_default_uploads_and_backup_disks_remain_local(): void
    {
        $this->assertSame('public', config('filesystems.uploads_disk'));
        $this->assertSame('local', config('filesystems.disks.public.driver'));
        $this->assertSame(storage_path('app/public'), config('filesystems.disks.public.root'));

        $this->assertSame(['backup'], config('backup.backup.destination.disks'));
        $this->assertSame('local', config('filesystems.disks.backup.driver'));
        $this->assertSame(storage_path('app/backups'), config('filesystems.disks.backup.root'));
    }

    public function test_r2_disks_have_expected_isolated_s3_configuration(): void
    {
        $uploads = config('filesystems.disks.r2_uploads');
        $this->assertSame('s3', $uploads['driver']);
        $this->assertSame('auto', $uploads['region']);
        $this->assertTrue($uploads['use_path_style_endpoint']);
        $this->assertSame('private', $uploads['visibility']);

        $backups = config('filesystems.disks.r2_backups');
        $this->assertSame('s3', $backups['driver']);
        $this->assertSame('auto', $backups['region']);
        $this->assertTrue($backups['use_path_style_endpoint']);
        $this->assertSame('private', $backups['visibility']);
    }

    public function test_r2_disks_build_flysystem_s3_adapters_without_network_calls(): void
    {
        config()->set('filesystems.disks.r2_uploads.key', 'test-uploads-key');
        config()->set('filesystems.disks.r2_uploads.secret', 'test-uploads-secret');
        config()->set('filesystems.disks.r2_uploads.bucket', 'cct-staging-uploads');
        config()->set('filesystems.disks.r2_uploads.endpoint', 'https://example-account.r2.cloudflarestorage.com');

        config()->set('filesystems.disks.r2_backups.key', 'test-backups-key');
        config()->set('filesystems.disks.r2_backups.secret', 'test-backups-secret');
        config()->set('filesystems.disks.r2_backups.bucket', 'cct-staging-backups');
        config()->set('filesystems.disks.r2_backups.endpoint', 'https://example-account.r2.cloudflarestorage.com');

        Storage::forgetDisk('r2_uploads');
        Storage::forgetDisk('r2_backups');

        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('r2_uploads')->getAdapter());
        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('r2_backups')->getAdapter());
    }

    public function test_missing_r2_credentials_do_not_break_local_disks(): void
    {
        config()->set('filesystems.disks.r2_uploads.key', null);
        config()->set('filesystems.disks.r2_uploads.secret', null);
        config()->set('filesystems.disks.r2_backups.key', null);
        config()->set('filesystems.disks.r2_backups.secret', null);

        $publicDisk = Storage::fake('public');
        $publicDisk->put('profile-pictures/sample.txt', 'ok');
        $this->assertTrue($publicDisk->exists('profile-pictures/sample.txt'));
    }
}
