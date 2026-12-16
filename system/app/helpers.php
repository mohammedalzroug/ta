<?php

use App\Support\Money;

if (! function_exists('money')) {
    function money($value, ?string $currency = 'LYD', bool $blankZero = false): string
    {
        return Money::format($value, $currency, $blankZero);
    }
}

if (! function_exists('amount')) {
    /** رقم بدون رمز العملة */
    function amount($value, int $decimals = 3, bool $blankZero = false): string
    {
        $minor = Money::toMinor($value ?? 0);
        if ($blankZero && $minor === 0) {
            return '';
        }

        return number_format($minor / Money::FACTOR, $decimals, '.', ',');
    }
}

if (! function_exists('setting')) {
    function setting(string $key, $default = null)
    {
        return \App\Models\Setting::get($key, $default);
    }
}
