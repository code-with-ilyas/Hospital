<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Validation\Rules\Password;

/**
 * Phase 7 password policy — driven by Hospital Settings so the admin can
 * tighten it without a code change. Applies to NEW passwords only (user
 * create/update, profile password change); existing passwords keep working
 * until they are changed.
 */
class PasswordPolicy
{
    public static function minLength(): int
    {
        return max(6, min(64, (int) Setting::get('password_min_length', 10)));
    }

    public static function requireMixedCase(): bool
    {
        return (string) Setting::get('password_require_mixed_case', '1') === '1';
    }

    public static function requireNumber(): bool
    {
        return (string) Setting::get('password_require_number', '1') === '1';
    }

    /** Laravel Password rule built from the current settings. */
    public static function rule(): Password
    {
        $rule = Password::min(static::minLength());
        if (static::requireMixedCase()) {
            $rule->mixedCase();
        }
        if (static::requireNumber()) {
            $rule->numbers();
        }

        return $rule;
    }

    /** Human-readable policy summary for forms. */
    public static function describe(): string
    {
        $parts = ['at least '.static::minLength().' characters'];
        if (static::requireMixedCase()) {
            $parts[] = 'upper and lower case letters';
        }
        if (static::requireNumber()) {
            $parts[] = 'a number';
        }

        return 'Password must contain '.implode(', ', $parts).'.';
    }
}
