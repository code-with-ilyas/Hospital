<?php

namespace App\Support;

/** Integer-paisa money helpers (Phase 4A stores all amounts as paisa). */
class Money
{
    public static function toPaisa(float|int|string|null $rupees): int
    {
        return (int) round(((float) $rupees) * 100);
    }

    public static function format(int $paisa): string
    {
        $rupees = $paisa / 100;

        return 'Rs '.number_format($rupees, $paisa % 100 === 0 ? 0 : 2);
    }

    /** PKR label used across Billing + Accounts (Phase 5A). */
    public static function pkr(int $paisa): string
    {
        $sign = $paisa < 0 ? '-' : '';
        $abs = abs($paisa);

        return $sign.'PKR '.number_format($abs / 100, $abs % 100 === 0 ? 0 : 2);
    }

    public static function rupees(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
