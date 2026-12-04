<?php

namespace Tests\Feature;

use Tests\TestCase;

class BackupConfigurationTest extends TestCase
{
    public function test_default_backup_destination_uses_local_backup_disk(): void
    {
        $this->assertSame(['backup'], config('backup.backup.destination.disks'));
        $this->assertSame(['backup'], config('backup.monitor_backups.0.disks'));
        $this->assertSame('local', config('filesystems.disks.backup.driver'));
        $this->assertSame(storage_path('app/backups'), config('filesystems.disks.backup.root'));
    }

    public function test_backup_destination_is_configurable_via_backup_disk_env(): void
    {
        $originalEnv = $_ENV['BACKUP_DISK'] ?? null;
        $originalServer = $_SERVER['BACKUP_DISK'] ?? null;
        $originalGetenv = getenv('BACKUP_DISK');

        try {
            putenv('BACKUP_DISK=s3');
            $_ENV['BACKUP_DISK'] = 's3';
            $_SERVER['BACKUP_DISK'] = 's3';

            $loaded = require config_path('backup.php');

            $this->assertSame(['s3'], $loaded['backup']['destination']['disks']);
            $this->assertSame(['s3'], $loaded['monitor_backups'][0]['disks']);

            putenv('BACKUP_DISK=');
            $_ENV['BACKUP_DISK'] = '';
            $_SERVER['BACKUP_DISK'] = '';

            $fallbackLoaded = require config_path('backup.php');

            $this->assertSame(['backup'], $fallbackLoaded['backup']['destination']['disks']);
            $this->assertSame(['backup'], $fallbackLoaded['monitor_backups'][0]['disks']);
        } finally {
            if ($originalGetenv === false) {
                putenv('BACKUP_DISK');
            } else {
                putenv('BACKUP_DISK=' . $originalGetenv);
            }

            if ($originalEnv === null) {
                unset($_ENV['BACKUP_DISK']);
            } else {
                $_ENV['BACKUP_DISK'] = $originalEnv;
            }

            if ($originalServer === null) {
                unset($_SERVER['BACKUP_DISK']);
            } else {
                $_SERVER['BACKUP_DISK'] = $originalServer;
            }
        }
    }

    public function test_existing_backup_configuration_and_cache_compatibility_remain_intact(): void
    {
        $loaded = require config_path('backup.php');

        $this->assertSame('default', $loaded['backup']['encryption']);
        $this->assertSame(7, $loaded['cleanup']['default_strategy']['keep_all_backups_for_days']);
        $this->assertSame([storage_path('app/public')], $loaded['backup']['source']['files']['include']);
        $this->assertArrayHasKey(
            \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class,
            $loaded['monitor_backups'][0]['health_checks']
        );

        // Ensure config array is serializable for `php artisan config:cache` (no closures)
        $exported = var_export($loaded, true);
        $this->assertIsString($exported);
        $this->assertStringNotContainsString('Closure', $exported);
    }
}
