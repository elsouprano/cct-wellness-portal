<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceSessionInactivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionHeartbeatController extends Controller
{
    /**
     * Refresh the authenticated user's session activity timestamp.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $timeoutSeconds = EnforceSessionInactivity::timeoutForRole($user?->role);
        $now = now()->timestamp;

        return response()->json([
            'active' => true,
            'timeout_seconds' => $timeoutSeconds,
            'warning_seconds' => EnforceSessionInactivity::warningLeadSeconds(),
            'server_now' => $now,
            'expires_at' => $now + $timeoutSeconds,
            'csrf_token' => csrf_token(),
        ]);
    }
}
