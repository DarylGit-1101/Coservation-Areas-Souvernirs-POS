<?php

namespace App\Support;

use App\Models\ShopSetting;
use InvalidArgumentException;

final class Money
{
    public static function currencyCode(): string
    {
        return ShopSetting::current()?->currency_code ?? 'MYR';
    }

    /**
     * Format integer minor units (cents/sen) for display without using floats.
     */
    public static function format(?int $cents, ?string $currency = null): string
    {
        if ($cents === null) {
            return '—';
        }

        $currency ??= self::currencyCode();
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $major = number_format(intdiv($abs, 100));
        $minor = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return "{$sign}{$currency} {$major}.{$minor}";
    }

    /**
     * Convert integer cents to a plain decimal string (e.g. 4500 -> "45.00") for form hydration.
     */
    public static function centsToDecimal(?int $cents): string
    {
        if ($cents === null) {
            return '0.00';
        }

        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $major = intdiv($abs, 100);
        $minor = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return "{$sign}{$major}.{$minor}";
    }

    /**
     * Parse a decimal currency string (e.g. "45.50") into integer cents without floating-point math.
     */
    public static function decimalToCents(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $normalized = trim(str_replace(',', '', $value));

        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Invalid monetary amount: {$value}");
        }

        $sign = $matches[1] === '-' ? -1 : 1;
        $major = (int) $matches[2];
        $minor = isset($matches[3]) ? (int) str_pad($matches[3], 2, '0', STR_PAD_RIGHT) : 0;

        return $sign * ($major * 100 + $minor);
    }

    /**
     * Format basis points (e.g. 600 -> "6.00%") without floating-point math.
     */
    public static function formatBps(?int $bps): string
    {
        if ($bps === null) {
            return 'Default';
        }

        $sign = $bps < 0 ? '-' : '';
        $abs = abs($bps);
        $whole = intdiv($abs, 100);
        $frac = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return "{$sign}{$whole}.{$frac}%";
    }
}
