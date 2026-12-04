<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

class DestructiveCommandProtectionTest extends TestCase
{
    /**
     * @var array<int, class-string>
     */
    private array $destructiveCommands = [
        FreshCommand::class,
        RefreshCommand::class,
        ResetCommand::class,
        RollbackCommand::class,
        WipeCommand::class,
    ];

    protected function tearDown(): void
    {
        DB::prohibitDestructiveCommands(false);

        parent::tearDown();
    }

    public function test_destructive_commands_are_not_prohibited_in_testing_environment(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        $this->assertFalse($this->app->isProduction());

        foreach ($this->destructiveCommands as $commandClass) {
            $this->assertFalse(
                $this->isCommandProhibited($commandClass),
                "{$commandClass} should not be prohibited in testing."
            );
        }
    }

    public function test_destructive_commands_remain_available_in_local_environment(): void
    {
        $originalEnv = $this->app['env'];

        try {
            $this->app['env'] = 'local';
            (new AppServiceProvider($this->app))->boot();

            $this->assertFalse($this->app->isProduction());

            foreach ($this->destructiveCommands as $commandClass) {
                $this->assertFalse(
                    $this->isCommandProhibited($commandClass),
                    "{$commandClass} should remain available in local development."
                );
            }
        } finally {
            $this->app['env'] = $originalEnv;
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_destructive_commands_are_prohibited_in_production_environment(): void
    {
        $originalEnv = $this->app['env'];

        try {
            $this->app['env'] = 'production';
            (new AppServiceProvider($this->app))->boot();

            $this->assertTrue($this->app->isProduction());

            foreach ($this->destructiveCommands as $commandClass) {
                $this->assertTrue(
                    $this->isCommandProhibited($commandClass),
                    "{$commandClass} must be prohibited in production."
                );
            }
        } finally {
            $this->app['env'] = $originalEnv;
            DB::prohibitDestructiveCommands(false);
        }
    }

    private function isCommandProhibited(string $commandClass): bool
    {
        $property = new ReflectionProperty($commandClass, 'prohibitedFromRunning');
        $property->setAccessible(true);

        return (bool) $property->getValue();
    }
}
