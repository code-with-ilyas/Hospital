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

    public static function rupees(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
