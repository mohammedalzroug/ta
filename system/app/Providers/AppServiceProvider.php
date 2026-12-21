<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // كل الصلاحيات تُفحص من جدول صلاحيات الدور
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability)
            // خيار في الإعدادات: السماح لموظفي المبيعات بعمل المرتجع (من خزينتهم فقط)؛ الافتراضي المحاسب فقط
            || ($ability === 'sales.return' && setting('cashier_returns', '0') === '1' && $user->hasPermission('sales.pos')) ?: null);
        Paginator::useBootstrapFive();
        // نطاق تاريخ شامل لليوم الأخير: التواريخ مخزنة «Y-m-d 00:00:00» فمقارنة نصية مع «Y-m-d» تُسقط آخر يوم
        \Illuminate\Database\Query\Builder::macro('whereDateBetween', function (string $column, $from, $to) {
            /** @var \Illuminate\Database\Query\Builder $this */
            return $this->where($column, '>=', substr((string) $from, 0, 10))
                ->where($column, '<', \Illuminate\Support\Carbon::parse(substr((string) $to, 0, 10))->addDay()->toDateString());
        });
        // واجهة الموقع الإلكتروني: 120 طلباً في الدقيقة لكل عنوان
        \Illuminate\Support\Facades\RateLimiter::for('web-api', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($r->ip()));
    }
}
