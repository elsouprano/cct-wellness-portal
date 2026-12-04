<?php

use Database\Seeders\FirstYearQuestionBankSeeder;
use Database\Seeders\UpperYearsQuestionBankSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('question-bank:import-1st-year', function () {
    $this->info('Starting 1st Year Question Bank import...');
    $this->call(FirstYearQuestionBankSeeder::class);
    $this->info('1st Year Import complete!');
})->purpose('Import 1st Year Question Bank items from Google Form specification');

Artisan::command('question-bank:import-upper-years', function () {
    $this->info('Starting 2nd-4th Year Question Bank import...');
    $this->call(UpperYearsQuestionBankSeeder::class);
    $this->info('2nd-4th Year Import complete!');
})->purpose('Import 2nd to 4th Year Question Bank items from Google Form specification');

Artisan::command('question-bank:import-all', function () {
    $this->info('Starting full Question Bank import (1st to 4th Year)...');
    $this->call(FirstYearQuestionBankSeeder::class);
    $this->call(UpperYearsQuestionBankSeeder::class);
    $this->info('All Question Banks imported successfully!');
})->purpose('Import all Question Bank items for all year levels');

/*
 * --------------------------------------------------------------------------
 * Database Backup Schedule
 * --------------------------------------------------------------------------
 *
 * Runs a full backup (MariaDB dump + storage/app/public files) daily at 2 AM.
 *
 * ⚠️  LOCAL / XAMPP DEVELOPMENT LIMITATION:
 * Laravel's task scheduler requires a real cron job to call `php artisan schedule:run`
 * every minute. This does NOT happen automatically on a local XAMPP/dev setup.
 *
 * To run the scheduler on your local machine you have three options:
 *
 *   Option A (manual, one-off): Just run the backup command directly:
 *     php artisan backup:run
 *
 *   Option B (Windows Task Scheduler): Set up a Windows Task that runs every
 *     minute and executes:
 *     php "C:\path\to\project\artisan" schedule:run
 *
 *   Option C (PRODUCTION / Linux server): Add this single cron entry:
 *     * * * * * cd /var/www/cct-wellness-portal && php artisan schedule:run >> /dev/null 2>&1
 *
 * TODO (PRODUCTION): Once hosted, set up the above cron entry on the server
 *   AND change the backup disk to an off-server cloud destination (see config/backup.php).
 */
$backupSchedules = [
    'backup:clean' => '01:30',
    'backup:run --only-db' => '02:00',
    'backup:monitor' => '03:00',
];

foreach ($backupSchedules as $command => $time) {
    Schedule::command($command)
        ->dailyAt($time)
        ->timezone('Asia/Manila')
        ->withoutOverlapping(180)
        ->onOneServer()
        ->appendOutputTo(storage_path('logs/backup.log'))
        ->onFailure(function () use ($command) {
            Log::error('Scheduled backup command failed.', [
                'command' => $command,
                'disks' => config('backup.backup.destination.disks'),
            ]);
        });
}

Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('auth:clear-resets')->daily();
