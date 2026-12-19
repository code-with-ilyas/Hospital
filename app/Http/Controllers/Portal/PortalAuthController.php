<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\PortalOtpService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Patient Portal login: MR number + registered phone OTP.
 *
 * The portal session (portal_patient_id) is completely separate from
 * staff auth — a staff login never opens the portal and a portal login
 * never opens the staff dashboard. Responses are generic: they never
 * reveal whether an MR number or phone exists.
 */
class PortalAuthController extends Controller
{
    public function __construct(private PortalOtpService $otp) {}

    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('portal_patient_id')) {
            return redirect()->route('portal.dashboard');
        }

        return view('portal.login');
    }

    /** Step 1: request the OTP (rate-limited at the route). */
    public function requestOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mr_number' => ['required', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $this->otp->requestLoginOtp($data['mr_number'], $data['phone']);

        $request->session()->put('portal_pending_mr', strtoupper(trim($data['mr_number'])));
        $request->session()->put('portal_pending_phone', $data['phone']);

        return redirect()->route('portal.otp')
            ->with('success', 'If the MR number and phone match our records, a 6-digit code has been sent to the registered phone. The code is valid for 5 minutes.');
    }

    public function showOtp(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('portal_pending_mr')) {
            return redirect()->route('portal.login');
        }

        return view('portal.otp', [
            'mrNumber' => $request->session()->get('portal_pending_mr'),
        ]);
    }

    /** Step 2: verify the OTP and open the portal session. */
    public function verifyOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $mr = (string) $request->session()->get('portal_pending_mr', '');
        $phone = (string) $request->session()->get('portal_pending_phone', '');

        $patient = $this->otp->verifyLoginOtp($mr, $phone, $data['code']);

        if (! $patient) {
            return back()->withErrors([
                'code' => 'That code is not valid. It may be wrong, expired, already used, or the login may be temporarily locked after too many attempts. Please request a new code.',
            ]);
        }

        $request->session()->forget(['portal_pending_mr', 'portal_pending_phone']);
        $request->session()->regenerate();
        $request->session()->put('portal_patient_id', $patient->id);
        $request->session()->put('portal_authenticated_at', now()->toDateTimeString());
        $request->session()->put('portal_last_activity_at', now());

        // Phase 7: successful portal logins are audited like staff logins.
        AuditLogger::log('portal.login', $patient, "Patient portal login for {$patient->mr_number}");

        return redirect()->route('portal.dashboard')
            ->with('success', 'Welcome, '.$patient->full_name.'. You are logged in to your patient portal.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $patientId = $request->session()->get('portal_patient_id');
        if ($patientId) {
            AuditLogger::log('portal.logout', \App\Models\Patient::find($patientId), 'Portal logout');
        }

        $request->session()->forget(['portal_patient_id', 'portal_authenticated_at', 'portal_pending_mr', 'portal_pending_phone']);
        $request->session()->regenerate();

        return redirect()->route('portal.login')->with('success', 'You have been logged out of the patient portal.');
    }
}
