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

if (! function_exists('per_page')) {
    /** عدد الصفوف في الصفحة؛ عند التصدير إلى Excel/PDF تُصدَّر كل الصفوف. */
    function per_page(int $default): int
    {
        return request()->query('per_page') === 'all' && in_array(request()->query('export'), ['xlsx', 'pdf'], true) ? 20000 : $default;
    }
}

if (! function_exists('company_name')) {
    /** اسم الشركة/المحل كما في الإعدادات (يظهر في الفواتير والتقارير والشاشات). */
    function company_name(): string
    {
        $name = trim((string) setting('company_name', ''));

        return $name !== '' ? $name : 'اسم الشركة';
    }
}
