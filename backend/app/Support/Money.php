<?php

namespace App\Support;

use App\Models\ShopSetting;
use InvalidArgumentException;

final class Money
{
    private static ?string $cachedCurrencyCode = null;

    public static function currencyCode(): string
    {
        return self::$cachedCurrencyCode ??= (ShopSetting::current()?->currency_code ?? 'MYR');
    }

    public static function clearCurrencyCache(): void
    {
        self::$cachedCurrencyCode = null;
    }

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
