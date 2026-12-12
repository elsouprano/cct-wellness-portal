<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GuidanceDirectorProvisionCommandTest extends TestCase
{
    use RefreshDatabase;

    private const TARGET_EMAIL = 'makimberleifae.besmonte@citycollegeoftagaytay.edu.ph';

    public function test_command_creates_guidance_director_when_confirmed_without_exposing_password_or_altering_existing_admin(): void
    {
        Notification::fake();

        $existingAdmin = User::factory()->create([
            'first_name' => 'Existing',
            'last_name' => 'Admin',
            'email' => 'existing.admin@citycollegeoftagaytay.edu.ph',
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $existingPasswordHash = $existingAdmin->password;

        $this->artisan('guidance-director:provision')
            ->expectsOutputToContain(self::TARGET_EMAIL)
            ->expectsConfirmation('Proceed with creating this Guidance Director account? Existing administrator accounts will not be modified.', 'yes')
            ->doesntExpectOutputToContain('$2y$')
            ->assertExitCode(0);

        $provisioned = User::where('email', self::TARGET_EMAIL)->first();
        $this->assertNotNull($provisioned);
        $this->assertSame('Ma. Kimberlei Fae', $provisioned->first_name);
        $this->assertSame('Besmonte', $provisioned->last_name);
        $this->assertSame('system_admin', $provisioned->role);
        $this->assertTrue((bool) $provisioned->is_active);
        $this->assertNotNull($provisioned->email_verified_at);
        $this->assertTrue($provisioned->isAdmin());
        $this->assertFalse(Hash::check('password', $provisioned->password));

        // No password reset or verification email sent automatically
        Notification::assertNothingSent();

        // Existing system_admin remains completely untouched
        $existingAdmin->refresh();
        $this->assertSame('Existing', $existingAdmin->first_name);
        $this->assertSame('Admin', $existingAdmin->last_name);
        $this->assertSame('existing.admin@citycollegeoftagaytay.edu.ph', $existingAdmin->email);
        $this->assertSame('system_admin', $existingAdmin->role);
        $this->assertTrue((bool) $existingAdmin->is_active);
        $this->assertSame($existingPasswordHash, $existingAdmin->password);

        // Both administrators coexist and can access admin routes
        $this->actingAs($existingAdmin)->get(route('manage.accounts.index'))->assertOk();
        $this->actingAs($provisioned)->get(route('manage.accounts.index'))->assertOk();
    }

    public function test_command_aborts_if_target_email_already_exists_without_creating_duplicate(): void
    {
        $this->artisan('guidance-director:provision')
            ->expectsConfirmation('Proceed with creating this Guidance Director account? Existing administrator accounts will not be modified.', 'yes')
            ->assertExitCode(0);

        $this->artisan('guidance-director:provision')
            ->expectsOutputToContain('already exists')
            ->assertExitCode(1);

        $this->assertSame(1, User::where('email', self::TARGET_EMAIL)->count());
    }

    public function test_cancellation_leaves_database_untouched(): void
    {
        $this->artisan('guidance-director:provision')
            ->expectsConfirmation('Proceed with creating this Guidance Director account? Existing administrator accounts will not be modified.', 'no')
            ->expectsOutputToContain('Provisioning cancelled')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['email' => self::TARGET_EMAIL]);
    }
}
