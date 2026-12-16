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
    }
}
