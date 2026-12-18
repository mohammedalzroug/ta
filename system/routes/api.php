<?php

use App\Http\Controllers\Api\WebCatalogController;
use App\Http\Middleware\WebApiAccess;
use Illuminate\Support\Facades\Route;

// واجهة الموقع الإلكتروني (قراءة فقط): أرصدة الأصناف وأسعارها
Route::prefix('v1')->middleware([WebApiAccess::class, 'throttle:web-api'])->group(function () {
    Route::match(['GET', 'OPTIONS'], '/items', [WebCatalogController::class, 'index'])->name('api.items');
    Route::match(['GET', 'OPTIONS'], '/items/{code}', [WebCatalogController::class, 'show'])->name('api.items.show');
    Route::match(['GET', 'OPTIONS'], '/categories', [WebCatalogController::class, 'categories'])->name('api.categories');
});
