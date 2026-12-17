<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemLedgerController;
use App\Http\Controllers\ItemSearchController;
use App\Http\Controllers\StockDocumentController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\JournalEntryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/password', [ProfileController::class, 'edit'])->name('password.edit');
    Route::put('/password', [ProfileController::class, 'update'])->name('password.update');

    Route::resource('branches', BranchController::class)->except(['show', 'destroy'])->middleware('can:branches.manage');
    Route::resource('users', UserController::class)->except(['show', 'destroy'])->middleware('can:users.manage');
    Route::resource('roles', RoleController::class)->except(['show', 'destroy'])->middleware('can:roles.manage');

    Route::get('/rates/lookup', [ExchangeRateController::class, 'lookup'])->name('rates.lookup');
    Route::middleware('can:rates.manage')->group(function () {
        Route::get('/rates', [ExchangeRateController::class, 'index'])->name('rates.index');
        Route::post('/rates', [ExchangeRateController::class, 'store'])->name('rates.store');
    });

    Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index')->middleware('can:accounts.view');
    Route::resource('accounts', AccountController::class)->except(['index', 'show'])->middleware('can:accounts.manage');

    Route::get('/journal', [JournalEntryController::class, 'index'])->name('journal.index')->middleware('can:journal.view');
    Route::get('/journal/create', [JournalEntryController::class, 'create'])->name('journal.create')->middleware('can:journal.create');
    Route::post('/journal', [JournalEntryController::class, 'store'])->name('journal.store')->middleware('can:journal.create');
    Route::get('/journal/{journal}', [JournalEntryController::class, 'show'])->name('journal.show')->middleware('can:journal.view');
    Route::post('/journal/{journal}/reverse', [JournalEntryController::class, 'reverse'])->name('journal.reverse')->middleware('can:journal.reverse');

    Route::get('/reports/ledger', [ReportController::class, 'ledger'])->name('reports.ledger')->middleware('can:reports.ledger');
    Route::get('/reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance')->middleware('can:reports.trial_balance');

    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/years', [SettingController::class, 'storeYear'])->name('settings.years.store');
        Route::put('/settings/years/{year}', [SettingController::class, 'updateYear'])->name('settings.years.update');
    });

    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index')->middleware('can:audit.view');

    // المخزون
    Route::get('/items/search', ItemSearchController::class)->name('items.search')->middleware('can:inventory.view');
    Route::get('/items', [ItemController::class, 'index'])->name('items.index')->middleware('can:inventory.view');
    Route::resource('items', ItemController::class)->except(['index', 'show'])->middleware('can:items.manage');
    Route::get('/items/{item}', [ItemController::class, 'show'])->name('items.show')->middleware('can:inventory.view');
    Route::get('/items/{item}/quick', [ItemController::class, 'quick'])->name('items.quick')->middleware('can:inventory.view');
    Route::middleware('can:items.manage')->group(function () {
        Route::get('/categories', [ItemCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [ItemCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [ItemCategoryController::class, 'update'])->name('categories.update');
    });
    Route::resource('warehouses', WarehouseController::class)->except(['show', 'destroy'])->middleware('can:warehouses.manage');
    Route::get('/stock-docs', [StockDocumentController::class, 'index'])->name('stock-docs.index')->middleware('can:inventory.view');
    Route::get('/stock-docs/new/{type}', [StockDocumentController::class, 'create'])->name('stock-docs.create');
    Route::post('/stock-docs/new/{type}', [StockDocumentController::class, 'store'])->name('stock-docs.store');
    Route::get('/stock-docs/{doc}', [StockDocumentController::class, 'show'])->name('stock-docs.show')->middleware('can:inventory.view');
    Route::get('/reports/stock', StockReportController::class)->name('reports.stock')->middleware('can:reports.stock');
    Route::get('/reports/item-ledger', ItemLedgerController::class)->name('reports.item-ledger')->middleware('can:inventory.view');
});
