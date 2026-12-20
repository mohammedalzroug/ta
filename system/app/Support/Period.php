<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** فترات جاهزة للتقارير: اليوم، الأسبوع، الشهر، الشهر الماضي، السنة، السنة الماضية، أو من/إلى */
class Period
{
    public const PRESETS = [
        'today' => 'اليوم',
        'yesterday' => 'أمس',
        'week' => 'هذا الأسبوع',
        'month' => 'هذا الشهر',
        'last_month' => 'الشهر الماضي',
        'year' => 'هذه السنة',
        'last_year' => 'السنة الماضية',
    ];

    /** @return array{0:string,1:string,2:?string} [من, إلى, الفترة الجاهزة] */
    public static function resolve(Request $request, string $default = 'month'): array
    {
        $preset = $request->query('period');
        if (! $preset && ($request->query('from') || $request->query('to'))) {
            $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
            $to = $request->query('to') ?: now()->toDateString();

            return [min($from, $to), max($from, $to), null];
        }
        $preset = isset(self::PRESETS[$preset]) ? $preset : $default;
        [$from, $to] = self::range($preset);

        return [$from, $to, $preset];
    }

    /** @return array{0:string,1:string} */
    public static function range(string $preset): array
    {
        $now = Carbon::now();

        return match ($preset) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'yesterday' => [$now->copy()->subDay()->toDateString(), $now->copy()->subDay()->toDateString()],
            'week' => [$now->copy()->startOfWeek(Carbon::SATURDAY)->toDateString(), $now->toDateString()], // الأسبوع يبدأ السبت
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'year' => [$now->copy()->startOfYear()->toDateString(), $now->toDateString()],
            'last_year' => [$now->copy()->subYear()->startOfYear()->toDateString(), $now->copy()->subYear()->endOfYear()->toDateString()],
            default => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
        };
    }
}
