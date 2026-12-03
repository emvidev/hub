<?php

namespace App\Support;

use NumberFormatter;

final class Currency
{
    /**
     * @var array<string, int>
     */
    public const FRACTION_DIGITS = [
        'AUD' => 2, 'BRL' => 2, 'CAD' => 2, 'CHF' => 2, 'CLP' => 0, 'CNY' => 2,
        'CZK' => 2, 'DKK' => 2, 'EUR' => 2, 'GBP' => 2, 'HKD' => 2, 'IDR' => 2,
        'INR' => 2, 'ISK' => 0, 'JPY' => 0, 'KRW' => 0, 'MXN' => 2, 'MYR' => 2,
        'NOK' => 2, 'NZD' => 2, 'PHP' => 2, 'PLN' => 2, 'SEK' => 2, 'SGD' => 2,
        'THB' => 2, 'TRY' => 2, 'TWD' => 2, 'USD' => 2, 'VND' => 0, 'ZAR' => 2,
    ];

    public static function fractionDigits(string $currency): int
    {
        return self::FRACTION_DIGITS[$currency] ?? 2;
    }

    public static function step(string $currency): string
    {
        $fractionDigits = self::fractionDigits($currency);

        return $fractionDigits === 0
            ? '1'
            : '0.'.str_repeat('0', $fractionDigits - 1).'1';
    }

    public static function toMinor(string $amount, string $currency): int
    {
        $digits = self::fractionDigits($currency);
        $normalized = trim($amount);

        if ($normalized === '' || ! preg_match('/^\d+(?:\.\d+)?$/', $normalized)) {
            return 0;
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $fractionPadded = str_pad(substr($fraction, 0, $digits), $digits, '0');

        return (int) ($whole.$fractionPadded);
    }

    public static function fromMinor(int $amountMinor, string $currency): string
    {
        $digits = self::fractionDigits($currency);

        if ($digits === 0) {
            return (string) $amountMinor;
        }

        $negative = $amountMinor < 0;
        $abs = abs($amountMinor);
        $divisor = 10 ** $digits;
        $whole = intdiv($abs, $divisor);
        $fraction = str_pad((string) ($abs % $divisor), $digits, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    public static function format(int $amountMinor, string $currency, ?string $locale = null): string
    {
        $digits = self::fractionDigits($currency);
        $displayDigits = ($currency === 'IDR' && $digits > 0 && ($amountMinor % (10 ** $digits)) === 0)
            ? 0
            : $digits;

        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $displayDigits);

        $formatted = $formatter->formatCurrency((float) self::fromMinor($amountMinor, $currency), $currency);

        return $formatted !== false ? $formatted : $currency.' '.self::fromMinor($amountMinor, $currency);
    }
}
