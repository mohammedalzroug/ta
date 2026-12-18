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
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ?: null);
        Paginator::useBootstrapFive();
        // واجهة الموقع الإلكتروني: 120 طلباً في الدقيقة لكل عنوان
        \Illuminate\Support\Facades\RateLimiter::for('web-api', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($r->ip()));
    }
}
