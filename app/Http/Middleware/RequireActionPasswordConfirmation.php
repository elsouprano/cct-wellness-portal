<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RequireActionPasswordConfirmation
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next, string $actionKey): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        $rateKey = $this->rateLimiterKey($user->id, $request->ip());

        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($rateKey);

            return $this->failedResponse(
                $request,
                "Too many failed password attempts. Please try again in {$seconds} seconds.",
                429
            );
        }

        // 1. Check single-use, action-scoped token issued by ActionPasswordConfirmationController
        $token = (string) ($request->input('confirm_token') ?? $request->query('confirm_token') ?? '');
        if ($token !== '') {
            $sessionKey = "action_confirm_tokens.{$token}";
            $tokenData = $request->session()->pull($sessionKey);

            if (
                is_array($tokenData)
                && (int) ($tokenData['user_id'] ?? 0) === (int) $user->id
                && ($tokenData['action_key'] ?? null) === $actionKey
                && (int) ($tokenData['expires_at'] ?? 0) >= now()->timestamp
            ) {
                return $next($request);
            }

            return $this->failedResponse(
                $request,
                'Password confirmation is invalid, expired, or does not match this action. Please verify your password again.',
                403
            );
        }

        // 2. Check direct inline password submission (non-GET requests only; never accept passwords in query strings)
        $password = ! $request->isMethod('GET') ? $request->input('confirm_password') : null;

        if (! is_string($password) || $password === '') {
            return $this->failedResponse(
                $request,
                'Please enter your current password to authorize this sensitive action.',
                422
            );
        }

        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($rateKey, self::DECAY_SECONDS);

            return $this->failedResponse(
                $request,
                'The provided password is incorrect.',
                422
            );
        }

        RateLimiter::clear($rateKey);

        return $next($request);
    }

    private function rateLimiterKey(int $userId, ?string $ip): string
    {
        return 'action-password-confirm:' . $userId . '|' . ($ip ?? 'unknown');
    }

    private function failedResponse(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => [
                    'confirm_password' => [$message],
                ],
            ], $status);
        }

        return back()
            ->withInput($request->except(['confirm_password', 'password', 'password_confirmation']))
            ->with('error', $message)
            ->withErrors(['confirm_password' => $message]);
    }
}
