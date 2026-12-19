<?php

namespace App\Http\Middleware;

use App\Models\Patient;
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
            $request->session()->forget(['portal_patient_id', 'portal_authenticated_at']);

            return redirect()->route('portal.login')
                ->with('error', 'Please log in to your patient portal to continue.');
        }

        $request->attributes->set('portal_patient', $patient);
        view()->share('portalPatient', $patient);

        return $next($request);
    }
}
