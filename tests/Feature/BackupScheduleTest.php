<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;
use Tests\TestCase;

class BackupScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_commands_are_scheduled_with_expected_times_timezone_and_protections(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $events = collect($schedule->events());

        $expected = [
            'backup:clean' => '30 1 * * *',
            'backup:run --only-db' => '0 2 * * *',
            'backup:monitor' => '0 3 * * *',
        ];

        foreach ($expected as $commandFragment => $expectedCron) {
            $event = $events->first(
                fn ($candidate) => str_contains((string) $candidate->command, $commandFragment)
            );

            $this->assertNotNull($event, "Expected scheduled command containing '{$commandFragment}'.");
            $this->assertSame($expectedCron, $event->expression);
            $this->assertSame('Asia/Manila', $event->timezone);
            $this->assertTrue($event->withoutOverlapping, "Overlap protection must be enabled for {$commandFragment}.");
            $this->assertSame(180, $event->expiresAt, "Overlap lock expiration must be 180 minutes for {$commandFragment}.");
            $this->assertTrue($event->onOneServer, "Single-server protection must be enabled for {$commandFragment}.");

            $afterCallbacks = $this->getEventAfterCallbacks($event);
            $this->assertNotEmpty($afterCallbacks, "Failure callback must be registered for {$commandFragment}.");
        }
    }

    public function test_scheduled_backup_failure_callback_logs_error_via_application_logger(): void
    {
        Log::spy();

        $schedule = $this->app->make(Schedule::class);
        $event = collect($schedule->events())->first(
            fn ($candidate) => str_contains((string) $candidate->command, 'backup:run --only-db')
        );

        $this->assertNotNull($event);

        $event->exitCode = 1;
        $event->callAfterCallbacks($this->app);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'Scheduled backup command failed.'
                    && ($context['command'] ?? null) === 'backup:run --only-db'
                    && is_array($context['disks'] ?? null);
            });
    }

    public function test_database_cache_store_supports_atomic_locks_for_on_one_server(): void
    {
        $this->assertSame('database', config('cache.stores.database.driver'));
        $this->assertTrue(Schema::hasTable('cache'));
        $this->assertTrue(Schema::hasTable('cache_locks'));

        $store = Cache::store('database')->getStore();
        $this->assertInstanceOf(LockProvider::class, $store);
    }

    /**
     * @return array<int, mixed>
     */
    private function getEventAfterCallbacks(object $event): array
    {
        $property = new ReflectionProperty($event, 'afterCallbacks');
        $property->setAccessible(true);

        return (array) $property->getValue($event);
    }
}
