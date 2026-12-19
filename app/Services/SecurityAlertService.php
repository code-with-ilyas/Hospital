<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\AuditLogger;

/**
 * Phase 7 failed-login alerts.
 *
 * When an account (email) or source IP reaches 5 failed sign-ins within
 * 15 minutes (counted from login_histories), every Super Admin and
 * Hospital Administrator gets ONE in-app alert for that account/IP in
 * that 15-minute window. Idempotency: the alert is keyed by
 * (identity, 15-minute window bucket) — repeat failures inside the same
 * window never create a second alert, and a later window alerts again.
 */
class SecurityAlertService
{
    public const THRESHOLD = 5;

    public const WINDOW_MINUTES = 15;

    public const ALERT_TYPE = 'security.failed_login';

    /** Call after recording a failed login. Returns true when an alert was sent. */
    public function checkFailedLogin(string $email, ?string $ip): bool
    {
        $since = now()->subMinutes(self::WINDOW_MINUTES);

        $byEmail = LoginHistory::where('successful', false)
            ->where('email', $email)->where('created_at', '>=', $since)->count();
        $byIp = $ip ? LoginHistory::where('successful', false)
            ->where('ip_address', $ip)->where('created_at', '>=', $since)->count() : 0;

        if ($byEmail < self::THRESHOLD && $byIp < self::THRESHOLD) {
            return false;
        }

        $identity = $byEmail >= self::THRESHOLD ? 'account '.$email : 'IP '.$ip;
        $windowKey = intdiv(now()->timestamp, self::WINDOW_MINUTES * 60);
        $url = '/audit-logs?action=security.failed_login_alert&window='.$windowKey.':'.md5($identity);

        $admins = User::role(['Super Admin', 'Hospital Administrator'])
            ->where('is_active', true)->get();

        $sent = false;
        foreach ($admins as $admin) {
            $exists = AppNotification::where('user_id', $admin->id)
                ->where('type', self::ALERT_TYPE)
                ->where('url', $url)->exists();
            if ($exists) {
                continue;
            }
            AppNotification::create([
                'user_id' => $admin->id,
                'type' => self::ALERT_TYPE,
                'title' => 'Security alert: repeated failed logins',
                'message' => '5 or more failed sign-in attempts for '.$identity.' within 15 minutes. Please review the Audit Logs and Login History.',
                'url' => $url,
            ]);
            $sent = true;
        }

        if ($sent) {
            AuditLogger::log('security.failed_login_alert', null, 'Failed-login alert sent to administrators for '.$identity);
        }

        return $sent;
    }
}
