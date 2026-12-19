<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Support\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 idle session timeout for staff (web guard).
 *
 * The limit comes from Hospital Settings (session_timeout_minutes,
 * default 120; 0 disables). Every authenticated request stamps
 * `last_activity_at` in the session; when the idle gap exceeds the
 * limit the user is signed out and sent back to the login page with a
 * clear message. Portal sessions get the same treatment in PortalAuth.
 */
class SessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $request->hasSession()) {
            $timeoutMinutes = (int) Setting::get('session_timeout_minutes', 120);
            $lastActivity = $request->session()->get('last_activity_at');

            if ($timeoutMinutes > 0 && $lastActivity && \Carbon\Carbon::parse($lastActivity)->diffInMinutes(now()) >= $timeoutMinutes) {
                AuditLogger::log('auth.session_timeout', $user, "Session timed out after {$timeoutMinutes} minutes idle");

                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->withErrors(['email' => 'Your session timed out after '.$timeoutMinutes.' minutes of inactivity. Please sign in again.']);
            }

            $request->session()->put('last_activity_at', now());
        }

        return $next($request);
    }
}
