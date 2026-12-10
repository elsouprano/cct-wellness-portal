<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trusted proxy IPs are configured in config/trustedproxy.php for config:cache compatibility
        $middleware->trustProxies(
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
        );
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\PreventBackHistory::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureAccountIsActive::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnforceSessionInactivity::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureSectionConfirmed::class);
        $middleware->alias([
            'counselor_or_admin' => \App\Http\Middleware\EnsureUserIsCounselorOrAdmin::class,
            'ensure_section_confirmed' => \App\Http\Middleware\EnsureSectionConfirmed::class,
            'ensure_account_active' => \App\Http\Middleware\EnsureAccountIsActive::class,
            'confirm_action_password' => \App\Http\Middleware\RequireActionPasswordConfirmation::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Routing\Exceptions\InvalidSignatureException $e, \Illuminate\Http\Request $request) {
            if ($request->routeIs('verification.verify') && $request->user() && ! $request->user()->hasVerifiedEmail()) {
                return redirect()->route('verification.notice')->with(
                    'verification_error',
                    'This verification link has expired or is invalid. Please request a new verification email below.'
                );
            }

            return null;
        });
    })->create();
