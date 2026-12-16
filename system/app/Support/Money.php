<?php

namespace App\Support;

/**
 * الحسابات المالية تتم بالأعداد الصحيحة (بالدرهم = 1/1000 دينار)
 * لتجنب أخطاء الكسور العشرية في الجمع والمقارنة.
 */
class Money
{
    public const SCALE = 3;
    public const FACTOR = 1000;

    /** تحويل مبلغ نصي أو رقمي إلى عدد صحيح بالوحدات الصغرى */
    public static function toMinor(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $s = str_replace([',', ' ', '٬'], '', (string) $value);
        $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        if (! is_numeric($s)) {
            throw new \InvalidArgumentException("مبلغ غير صالح: {$value}");
        }
        $negative = str_starts_with($s, '-');
        $s = ltrim($s, '+-');
        if (stripos($s, 'e') !== false) {
            $s = number_format((float) $s, 6, '.', '');
        }
        [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
        $frac = str_pad($frac, self::SCALE + 1, '0');
        $minor = (int) ($int === '' ? '0' : $int) * self::FACTOR + (int) substr($frac, 0, self::SCALE);
        if ((int) $frac[self::SCALE] >= 5) {
            $minor++; // تقريب نصف للأعلى
        }

        return $negative ? -$minor : $minor;
    }

    public static function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return $sign.intdiv($abs, self::FACTOR).'.'.str_pad((string) ($abs % self::FACTOR), self::SCALE, '0', STR_PAD_LEFT);
    }

    public static function normalize(string|int|float|null $value): string
    {
        return self::fromMinor(self::toMinor($value));
    }

    /** ضرب مبلغ في سعر صرف (حتى 4 خانات) مع التقريب لثلاث خانات */
    public static function multiply(string|int|float $amount, string|int|float $rate): string
    {
        $a = self::toMinor($amount);           // ×1000
        $r = (int) round(((float) $rate) * 10000); // ×10000
        $product = $a * $r;                    // ×10^7
        $minor = intdiv(abs($product) + 5000, 10000) * ($product < 0 ? -1 : 1);

        return self::fromMinor($minor);
    }

    public static function isZero(string|int|float|null $value): bool
    {
        return self::toMinor($value) === 0;
    }

    public static function format(string|int|float|null $value, ?string $currency = 'LYD', bool $blankZero = false): string
    {
        $minor = self::toMinor($value ?? 0);
        if ($blankZero && $minor === 0) {
            return '';
        }
        $decimals = $currency === 'USD' ? 2 : 3;
        $text = number_format($minor / self::FACTOR, $decimals, '.', ',');

        return match ($currency) {
            'LYD' => $text.' د.ل',
            'USD' => $text.' $',
            default => $text,
        };
    }
}
