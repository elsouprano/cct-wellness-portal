<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionInactivity
{
    public const SESSION_ACTIVITY_KEY = 'inactivity_last_activity_at';

    public static function timeoutForRole(?string $role): int
    {
        $timeouts = config('session.inactivity_timeouts', []);

        if ($role !== null && isset($timeouts[$role])) {
            return (int) $timeouts[$role];
        }

        return (int) ($timeouts['default'] ?? 900);
    }

    public static function warningLeadSeconds(): int
    {
        return (int) config('session.inactivity_warning_seconds', 60);
    }

    /**
     * Enforce role-based server-side session inactivity expiration.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        if ($request->routeIs('logout')) {
            return $next($request);
        }

        $user = Auth::user();
        $timeoutSeconds = self::timeoutForRole($user?->role);
        $now = now()->timestamp;
        $lastActivity = $request->session()->get(self::SESSION_ACTIVITY_KEY);

        if ($lastActivity !== null && ($now - (int) $lastActivity) >= $timeoutSeconds) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session has expired due to inactivity. Please log in again.',
                    'redirect' => route('login'),
                ], 401);
            }

            return redirect()->route('login')->with(
                'status',
                'Your session expired due to inactivity. Please log in again.'
            );
        }

        $request->session()->put(self::SESSION_ACTIVITY_KEY, $now);

        return $next($request);
    }
}
