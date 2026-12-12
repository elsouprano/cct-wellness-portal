<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());

        if ($this->app->environment(['staging', 'production'])
            && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Mail::extend('brevo', function (array $config = []) {
            $apiKey = trim((string) ($config['key'] ?? config('services.brevo.key') ?? ''));

            if ($apiKey === '') {
                throw new \RuntimeException('Brevo API key is not configured.');
            }

            return new BrevoTransport($apiKey);
        });

        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage)
                ->subject('Verify Your Email Address — Guidance and Counseling Services (City College of Tagaytay)')
                ->view(
                    ['emails.verify-email', 'emails.verify-email-text'],
                    [
                        'user' => $notifiable,
                        'verificationUrl' => $url,
                        'expireMinutes' => (int) config('auth.verification.expire', 60),
                        'logoUrl' => asset('images/guidance-logo.png'),
                    ]
                );
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $brokerName = (string) config('auth.defaults.passwords', 'users');
            $expireMinutes = (int) config("auth.passwords.{$brokerName}.expire", 60);

            return (new MailMessage)
                ->subject('Reset Your Password — Guidance and Counseling Services (City College of Tagaytay)')
                ->view(
                    ['emails.reset-password', 'emails.reset-password-text'],
                    [
                        'user' => $notifiable,
                        'resetUrl' => $resetUrl,
                        'expireMinutes' => $expireMinutes,
                        'logoUrl' => asset('images/guidance-logo.png'),
                    ]
                );
        });
    }
}
