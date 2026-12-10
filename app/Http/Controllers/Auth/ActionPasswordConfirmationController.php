<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ActionPasswordConfirmationController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 60;
    private const TOKEN_TTL_SECONDS = 60;

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $rateKey = 'action-password-confirm:' . $user->id . '|' . ($request->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($rateKey);

            return response()->json([
                'message' => "Too many failed password attempts. Please try again in {$seconds} seconds.",
                'errors' => [
                    'password' => ["Too many failed password attempts. Please try again in {$seconds} seconds."],
                ],
            ], 429);
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'action_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/'],
        ]);

        if (! Hash::check($validated['password'], (string) $user->password)) {
            RateLimiter::hit($rateKey, self::DECAY_SECONDS);

            return response()->json([
                'message' => 'The provided password is incorrect.',
                'errors' => [
                    'password' => ['The provided password is incorrect.'],
                ],
            ], 422);
        }

        RateLimiter::clear($rateKey);

        $token = Str::random(40);

        // Keep at most 10 pending single-use tokens in session
        $tokens = $request->session()->get('action_confirm_tokens', []);
        if (count($tokens) >= 10) {
            $tokens = array_slice($tokens, -9, null, true);
        }
        $tokens[$token] = [
            'user_id' => $user->id,
            'action_key' => $validated['action_key'],
            'expires_at' => now()->addSeconds(self::TOKEN_TTL_SECONDS)->timestamp,
        ];
        $request->session()->put('action_confirm_tokens', $tokens);

        return response()->json([
            'verified' => true,
            'confirm_token' => $token,
        ]);
    }
}
