<?php

namespace App\Domain\Support;

/** Decimal-string money helpers (bcmath). Never use floats for money. */
final class Money
{
    public const WORK_SCALE = 12;

    /** Round half away from zero to $scale decimals. */
    public static function round(string $x, int $scale = 2): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';
        if ($scale === 0) {
            $half = '0.5';
        }

        return bccomp($x, '0', self::WORK_SCALE) >= 0
            ? bcadd($x, $half, $scale)
            : bcsub($x, $half, $scale);
    }

    public static function cmp(string $a, string $b, int $s = 2): int
    {
        return bccomp($a, $b, $s);
    }

    public static function min(string $a, string $b): string
    {
        return self::cmp($a, $b) <= 0 ? $a : $b;
    }

    public static function format(string $amount): string
    {
        $normalized = bcadd($amount, '0', 2);
        $negative = bccomp($normalized, '0', 2) < 0;
        $absolute = $negative ? substr($normalized, 1) : $normalized;
        [$whole, $fraction] = explode('.', $absolute, 2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole) ?? $whole;

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }
}
