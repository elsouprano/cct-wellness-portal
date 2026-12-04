<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceSessionInactivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SessionInactivityTimeoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_lifetime_is_at_least_student_timeout(): void
    {
        $this->assertGreaterThanOrEqual(15, config('session.lifetime'));
        $this->assertSame(600, config('session.inactivity_timeouts.system_admin'));
        $this->assertSame(600, config('session.inactivity_timeouts.guidance_counselor'));
        $this->assertSame(900, config('session.inactivity_timeouts.student'));
        $this->assertSame(60, config('session.inactivity_warning_seconds'));
    }

    public function test_system_admin_remains_authenticated_before_ten_minutes_and_logs_out_at_ten_minutes(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->get('/dashboard')->assertOk();

        $this->travel(9)->minutes();
        $this->travel(59)->seconds();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($admin);

        $this->travel(10)->minutes();
        $response = $this->get('/dashboard');
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'Your session expired due to inactivity. Please log in again.');
        $this->assertGuest();
    }

    public function test_guidance_counselor_remains_authenticated_before_ten_minutes_and_logs_out_at_ten_minutes(): void
    {
        $this->freezeTime();
        $counselor = User::factory()->create(['role' => 'guidance_counselor']);

        $this->actingAs($counselor)->get('/dashboard')->assertOk();

        $this->travel(9)->minutes();
        $this->travel(59)->seconds();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($counselor);

        $this->travel(10)->minutes();
        $response = $this->get('/dashboard');
        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_student_remains_authenticated_before_fifteen_minutes_and_logs_out_at_fifteen_minutes(): void
    {
        $this->freezeTime();
        $student = User::factory()->create([
            'role' => 'student',
            'needs_section_confirmation' => false,
        ]);

        $this->actingAs($student)->get('/dashboard')->assertOk();

        $this->travel(14)->minutes();
        $this->travel(59)->seconds();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($student);

        $this->travel(15)->minutes();
        $response = $this->get('/dashboard');
        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_stay_logged_in_heartbeat_refreshes_inactivity_timestamp(): void
    {
        $this->freezeTime();
        $counselor = User::factory()->create(['role' => 'guidance_counselor']);

        $this->actingAs($counselor)->get('/dashboard')->assertOk();

        $this->travel(9)->minutes();
        $heartbeat = $this->postJson(route('session.heartbeat'));
        $heartbeat->assertOk()
            ->assertJson([
                'active' => true,
                'timeout_seconds' => 600,
                'warning_seconds' => 60,
            ]);

        // Another 9 minutes (18 total since login, 9 since heartbeat) should still be active
        $this->travel(9)->minutes();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($counselor);
    }

    public function test_expired_ajax_request_receives_http_401_and_invalidates_session(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)->get('/dashboard')->assertOk();

        $this->travel(10)->minutes();
        $response = $this->postJson(route('session.heartbeat'));

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Your session has expired due to inactivity. Please log in again.',
                'redirect' => route('login'),
            ]);
        $this->assertGuest();
    }

    public function test_guests_are_not_affected_and_cannot_call_heartbeat(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/forgot-password')->assertOk();

        $this->postJson(route('session.heartbeat'))->assertStatus(401);
    }

    public function test_remember_me_does_not_silently_restore_expired_session(): void
    {
        $this->freezeTime();
        $student = User::factory()->create([
            'role' => 'student',
            'needs_section_confirmation' => false,
        ]);

        $loginResponse = $this->post('/login', [
            'identifier' => $student->email,
            'password' => 'password',
            'remember' => 'on',
        ]);
        $loginResponse->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($student);

        $recallerName = Auth::guard('web')->getRecallerName();
        $loginResponse->assertCookie($recallerName);
        $originalRememberToken = $student->fresh()->remember_token;
        $this->assertNotNull($originalRememberToken);

        $this->travel(15)->minutes();

        $expiredResponse = $this->get('/dashboard');
        $expiredResponse->assertRedirect(route('login'));
        $this->assertGuest();

        // Remember token must be rotated so the old recaller cookie cannot silently re-login
        $this->assertNotSame($originalRememberToken, $student->fresh()->remember_token);
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_portal_renders_role_specific_inactivity_modal_attributes_without_pii(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);
        $adminPage = $this->actingAs($admin)->get('/dashboard');
        $adminPage->assertOk();
        $adminPage->assertSee('id="session-inactivity-monitor"', false);
        $adminPage->assertSee('data-timeout-seconds="600"', false);
        $adminPage->assertSee('data-warning-seconds="60"', false);
        $adminPage->assertSee('Stay Logged In', false);
        $adminPage->assertSee('Log Out Now', false);

        $student = User::factory()->create([
            'role' => 'student',
            'needs_section_confirmation' => false,
        ]);
        $studentPage = $this->actingAs($student)->get('/dashboard');
        $studentPage->assertOk();
        $studentPage->assertSee('data-timeout-seconds="900"', false);
        $this->assertSame(900, EnforceSessionInactivity::timeoutForRole($student->role));
    }

    public function test_expired_authenticated_user_cannot_access_verify_email_routes(): void
    {
        $this->freezeTime();
        $student = User::factory()->unverified()->create(['role' => 'student']);

        // Non-expired user can access /verify-email
        $this->actingAs($student)->get('/verify-email')->assertOk();

        // Expired student hitting /verify-email is logged out
        $this->travel(15)->minutes();
        $this->get('/verify-email')->assertRedirect(route('login'));
        $this->assertGuest();

        // Re-authenticate, expire again, and hit signed verification URL
        $this->actingAs($student)->get('/verify-email')->assertOk();
        $signedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $student->id, 'hash' => sha1($student->email)]
        );

        $this->travel(15)->minutes();
        $this->get($signedUrl)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($student->fresh()->hasVerifiedEmail());
    }
}
