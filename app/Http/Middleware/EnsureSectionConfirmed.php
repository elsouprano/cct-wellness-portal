<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSectionConfirmed
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            $user = auth()->user();

            if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail()) {
                return $next($request);
            }

            if ($user->role === 'student' && $user->needsAcademicYearConfirmation()) {
                // Allow confirmation, email verification, and logout routes to prevent redirect loops
                if ($request->routeIs('student.section-confirmation.*', 'verification.*', 'logout')) {
                    return $next($request);
                }

                return redirect()->route('student.section-confirmation.show');
            }

            // If confirmation is already complete, prevent accessing confirmation page directly
            if ($request->routeIs('student.section-confirmation.*')) {
                return redirect()->route('dashboard');
            }
        }

        return $next($request);
    }
}
