<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_succeeds_before_five_minutes_and_at_exact_boundary(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();

        Notification::fake();
        $user->sendEmailVerificationNotification();

        $verificationUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$verificationUrl) {
            $mail = $notification->toMail($user);
            $verificationUrl = $mail->viewData['verificationUrl'] ?? null;

            return is_string($verificationUrl);
        });

        // At 4m 59s (299s) -> still valid
        $this->travel(299)->seconds();
        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // Second unverified user at exact 5m 00s (300s) boundary -> still valid (`now > expires` is false)
        $this->freezeTime();
        $boundaryUser = User::factory()->unverified()->create();
        $boundaryUrl = null;
        $boundaryUser->sendEmailVerificationNotification();
        Notification::assertSentTo($boundaryUser, VerifyEmail::class, function (VerifyEmail $notification) use ($boundaryUser, &$boundaryUrl) {
            $boundaryUrl = $notification->toMail($boundaryUser)->viewData['verificationUrl'] ?? null;

            return is_string($boundaryUrl);
        });

        $this->travel(300)->seconds();
        $this->actingAs($boundaryUser)->get($boundaryUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertTrue($boundaryUser->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_expires_after_five_minutes_and_redirects_with_message(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();

        Notification::fake();
        $user->sendEmailVerificationNotification();

        $verificationUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$verificationUrl) {
            $verificationUrl = $notification->toMail($user)->viewData['verificationUrl'] ?? null;

            return is_string($verificationUrl);
        });

        // 5m 01s (301s) -> expired
        $this->travel(301)->seconds();

        $response = $this->actingAs($user)->get($verificationUrl);

        $response->assertRedirect(route('verification.notice'));
        $response->assertSessionHas(
            'verification_error',
            'This verification link has expired or is invalid. Please request a new verification email below.'
        );
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->followingRedirects()->actingAs($user)->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Resend Verification Email');
    }

    public function test_invalid_signature_on_verification_link_shows_user_facing_message(): void
    {
        $user = User::factory()->unverified()->create();

        $tamperedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(5),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        ).'tampered';

        $response = $this->actingAs($user)->get($tamperedUrl);

        $response->assertRedirect(route('verification.notice'));
        $response->assertSessionHas(
            'verification_error',
            'This verification link has expired or is invalid. Please request a new verification email below.'
        );
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resend_issues_new_valid_link_while_old_link_keeps_its_own_expiration(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();

        Notification::fake();
        $user->sendEmailVerificationNotification();

        $firstUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$firstUrl) {
            $firstUrl = $notification->toMail($user)->viewData['verificationUrl'] ?? null;

            return is_string($firstUrl);
        });

        // Advance 4 minutes, resend a new verification email
        $this->travel(4)->minutes();
        Notification::fake();
        $this->actingAs($user)->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-sent');

        $secondUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$secondUrl) {
            $secondUrl = $notification->toMail($user)->viewData['verificationUrl'] ?? null;

            return is_string($secondUrl);
        });

        // Advance 2 more minutes (6m from firstUrl -> expired; 2m from secondUrl -> valid)
        $this->travel(2)->minutes();

        $this->actingAs($user)->get($firstUrl)
            ->assertRedirect(route('verification.notice'));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user)->get($secondUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_reusing_verification_link_after_verification_does_not_refire_verified_event(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(5),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        Event::fake([Verified::class]);

        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        Event::assertDispatchedTimes(Verified::class, 1);

        // Reuse within 5 minutes
        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_verification_html_and_plain_text_emails_display_five_minutes_and_password_reset_stays_60(): void
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail())->toMail($user);
        $html = view($mail->view[0], $mail->viewData)->render();
        $text = view($mail->view[1], $mail->viewData)->render();

        $this->assertStringContainsString('5 minutes', $html);
        $this->assertStringContainsString('5 minutes', $text);
        $this->assertSame(5, config('auth.verification.expire'));
        $this->assertSame(60, config('auth.passwords.users.expire'));
    }
}
