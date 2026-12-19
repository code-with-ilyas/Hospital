<?php

namespace App\Http\Middleware;

use App\Models\Patient;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Patient Portal session guard — deliberately separate from staff auth.
 *
 * Portal access comes ONLY from the `portal_patient_id` session key set
 * after a verified MR + phone OTP login. A staff (web guard) session
 * never grants portal access, and a portal session never grants staff
 * access (staff routes keep using the `auth` middleware).
 */
class PortalAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $patientId = $request->session()->get('portal_patient_id');
        $patient = $patientId
            ? Patient::where('status', 'active')->where('is_unknown', false)->find($patientId)
            : null;

        if (! $patient) {
            $request->session()->forget(['portal_patient_id', 'portal_authenticated_at', 'portal_last_activity_at']);

            return redirect()->route('portal.login')
                ->with('error', 'Please log in to your patient portal to continue.');
        }

        // Phase 7: portal sessions respect the same idle timeout as staff.
        $timeoutMinutes = (int) Setting::get('session_timeout_minutes', 120);
        $lastActivity = $request->session()->get('portal_last_activity_at');
        if ($timeoutMinutes > 0 && $lastActivity && \Carbon\Carbon::parse($lastActivity)->diffInMinutes(now()) >= $timeoutMinutes) {
            $request->session()->forget(['portal_patient_id', 'portal_authenticated_at', 'portal_last_activity_at']);

            return redirect()->route('portal.login')
                ->with('error', 'Your portal session timed out after '.$timeoutMinutes.' minutes of inactivity. Please log in again.');
        }
        $request->session()->put('portal_last_activity_at', now());

        $request->attributes->set('portal_patient', $patient);
        view()->share('portalPatient', $patient);

        return $next($request);
    }
}
