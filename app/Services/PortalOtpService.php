<?php

namespace App\Services;

use App\Models\Patient;
use App\Models\PatientPortalOtp;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\Hash;

/**
 * Patient Portal OTP login: MR number + the phone on the hospital record.
 *
 * Rules (preview safety rule 9):
 *  - 6-digit code, stored only as a bcrypt hash, valid 5 minutes;
 *  - single-use — a consumed code can never log in twice;
 *  - 5 wrong attempts lock the challenge for 15 minutes;
 *  - the phone must match the patient record (last-10-digit comparison,
 *    so 03xx… and +92 3xx… both work);
 *  - responses are generic — they never reveal whether an MR number or
 *    phone exists;
 *  - delivery goes through NotificationService (honest log); the code is
 *    never shown in the portal UI.
 */
class PortalOtpService
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Request a login OTP. Always returns the same generic message; the
     * boolean is for internal use/tests only and must not leak to the UI.
     */
    public function requestLoginOtp(string $mrNumber, string $phone): bool
    {
        $patient = $this->findPatient($mrNumber, $phone);

        AuditLogger::log('portal.otp_requested', $patient,
            'Portal OTP requested for MR '.strtoupper(trim($mrNumber)).($patient ? ' (matched)' : ' (no match — generic response sent)'));

        if (! $patient) {
            return false;
        }

        return $this->issue($patient, 'login', $patient->phone);
    }

    /** Request an OTP to a NEW phone number (profile phone update). */
    public function requestPhoneUpdateOtp(Patient $patient, string $newPhone): bool
    {
        return $this->issue($patient, 'phone_update', $newPhone);
    }

    /**
     * Verify a login OTP. Returns the patient on success, null on any
     * failure (wrong / expired / reused / locked / mismatched phone).
     */
    public function verifyLoginOtp(string $mrNumber, string $phone, string $code): ?Patient
    {
        $patient = $this->findPatient($mrNumber, $phone);
        if (! $patient) {
            AuditLogger::log('portal.login_failed', null,
                'Portal login failed for MR '.strtoupper(trim($mrNumber)).' (no matching patient/phone)');

            return null;
        }

        return $this->verify($patient, 'login', $code) ? $patient : null;
    }

    /** Verify a phone-update OTP and apply the new number. */
    public function verifyPhoneUpdateOtp(Patient $patient, string $code): bool
    {
        $otp = $this->latestChallenge($patient, 'phone_update');
        if (! $this->verify($patient, 'phone_update', $code)) {
            return false;
        }

        $patient->forceFill(['phone' => $otp->phone])->save();
        AuditLogger::log('portal.phone_updated', $patient,
            "Portal phone updated for {$patient->mr_number} after OTP verification");

        return true;
    }

    /** Is this patient currently locked out of portal OTP login? */
    public function isLocked(Patient $patient): bool
    {
        $otp = $this->latestChallenge($patient, 'login');

        return $otp !== null && $otp->isLocked();
    }

    /* ------------------------------------------------------------------ */

    private function issue(Patient $patient, string $purpose, string $recipientPhone): bool
    {
        $latest = $this->latestChallenge($patient, $purpose);
        if ($latest && $latest->isLocked()) {
            return false; // locked out — generic response, no new code
        }

        // Invalidate any still-open challenge so only the newest code works.
        PatientPortalOtp::where('patient_id', $patient->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = PatientPortalOtp::create([
            'patient_id' => $patient->id,
            'mr_number' => $patient->mr_number,
            'phone' => $recipientPhone,
            'purpose' => $purpose,
            'otp_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(PatientPortalOtp::VALID_MINUTES),
            'attempts' => 0,
            'ip_address' => request()?->ip(),
        ]);

        $this->notifications->safe(fn (NotificationService $n) => $n->sendPortalOtp($patient, $code, $otp->id, $recipientPhone));

        return true;
    }

    private function verify(Patient $patient, string $purpose, string $code): bool
    {
        $otp = $this->latestChallenge($patient, $purpose);

        if (! $otp || $otp->consumed_at !== null) {
            $this->auditFailure($patient, $purpose, 'no active code (never issued, already used, or superseded)');

            return false;
        }

        if ($otp->isLocked()) {
            $this->auditFailure($patient, $purpose, 'locked after too many wrong attempts');

            return false;
        }

        if ($otp->expires_at->isPast()) {
            $otp->forceFill(['consumed_at' => now()])->save();
            $this->auditFailure($patient, $purpose, 'code expired');

            return false;
        }

        if (! Hash::check(trim($code), $otp->otp_hash)) {
            $attempts = $otp->attempts + 1;
            $locked = $attempts >= PatientPortalOtp::MAX_ATTEMPTS;
            $otp->forceFill([
                'attempts' => $attempts,
                'locked_until' => $locked ? now()->addMinutes(PatientPortalOtp::LOCK_MINUTES) : $otp->locked_until,
                'consumed_at' => $locked ? now() : null,
            ])->save();
            $this->auditFailure($patient, $purpose, "wrong code (attempt {$attempts} of ".PatientPortalOtp::MAX_ATTEMPTS.')'.($locked ? ' — locked for '.PatientPortalOtp::LOCK_MINUTES.' minutes' : ''));

            return false;
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        if ($purpose === 'login') {
            AuditLogger::log('portal.login_success', $patient,
                "Portal login success: {$patient->full_name} ({$patient->mr_number})");
        }

        return true;
    }

    private function latestChallenge(Patient $patient, string $purpose): ?PatientPortalOtp
    {
        return PatientPortalOtp::where('patient_id', $patient->id)
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();
    }

    /**
     * MR number (case-insensitive) + phone matching the record's last 10
     * digits. Unknown/inactive patients never match.
     */
    private function findPatient(string $mrNumber, string $phone): ?Patient
    {
        $mr = strtoupper(trim($mrNumber));
        if ($mr === '') {
            return null;
        }

        $patient = Patient::whereRaw('UPPER(mr_number) = ?', [$mr])
            ->where('status', 'active')
            ->where('is_unknown', false)
            ->first();

        if (! $patient || ! $patient->phone) {
            return null;
        }

        return self::phonesMatch($patient->phone, $phone) ? $patient : null;
    }

    /** Format-insensitive Pakistani phone comparison (last 10 digits). */
    public static function phonesMatch(?string $a, ?string $b): bool
    {
        $tail = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p), -10);
        $ta = $tail($a);
        $tb = $tail($b);

        return strlen($ta) === 10 && $ta === $tb;
    }

    private function auditFailure(Patient $patient, string $purpose, string $reason): void
    {
        AuditLogger::log('portal.login_failed', $patient,
            "Portal {$purpose} verification failed for {$patient->mr_number}: {$reason}");
    }
}
