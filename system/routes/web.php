<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\ClosingController;
use App\Http\Controllers\FinanceReportController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\CommissionRuleController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\CurrencyExchangeController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerReceiptController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\PurchaseReportController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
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
    Route::post('/accounts/quick', [AccountController::class, 'quick'])->name('accounts.quick')->middleware('can:accounts.manage');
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
        Route::get('/settings/web-api', [\App\Http\Controllers\WebApiSettingsController::class, 'edit'])->name('web-api.edit');
        Route::put('/settings/web-api', [\App\Http\Controllers\WebApiSettingsController::class, 'update'])->name('web-api.update');
        Route::post('/settings/web-api/key', [\App\Http\Controllers\WebApiSettingsController::class, 'regenerate'])->name('web-api.key');
        Route::get('/settings/backup', [\App\Http\Controllers\BackupController::class, 'index'])->name('backup.index');
        Route::post('/settings/backup', [\App\Http\Controllers\BackupController::class, 'download'])->name('backup.download')->middleware('throttle:10,1');
        Route::get('/settings/reset', [\App\Http\Controllers\DataResetController::class, 'edit'])->name('data-reset.edit');
        Route::post('/settings/reset', [\App\Http\Controllers\DataResetController::class, 'store'])->name('data-reset.store');
        Route::post('/settings/years', [SettingController::class, 'storeYear'])->name('settings.years.store');
        Route::put('/settings/years/{year}', [SettingController::class, 'updateYear'])->name('settings.years.update');
        Route::get('/settings/printers', [\App\Http\Controllers\PrinterController::class, 'index'])->name('printers.index');
        Route::post('/settings/printers', [\App\Http\Controllers\PrinterController::class, 'store'])->name('printers.store');
        Route::get('/settings/printers/{printer}', [\App\Http\Controllers\PrinterController::class, 'edit'])->name('printers.edit');
        Route::put('/settings/printers/{printer}', [\App\Http\Controllers\PrinterController::class, 'update'])->name('printers.update');
        Route::delete('/settings/printers/{printer}', [\App\Http\Controllers\PrinterController::class, 'destroy'])->name('printers.destroy');
    });

    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index')->middleware('can:audit.view');
    Route::get('/integrity', [\App\Http\Controllers\IntegrityController::class, 'index'])->name('integrity.index')->middleware('can:reports.financial');

    // المخزون
    Route::get('/items/search', ItemSearchController::class)->name('items.search');
    Route::middleware('can:stock.opening')->group(function () {
        Route::get('/stock-import', [\App\Http\Controllers\StockImportController::class, 'create'])->name('stock-import.create');
        Route::get('/stock-import/template', [\App\Http\Controllers\StockImportController::class, 'template'])->name('stock-import.template');
        Route::post('/stock-import/preview', [\App\Http\Controllers\StockImportController::class, 'preview'])->name('stock-import.preview');
        Route::post('/stock-import', [\App\Http\Controllers\StockImportController::class, 'store'])->name('stock-import.store');
    });
    Route::get('/prices', [\App\Http\Controllers\PriceUpdateController::class, 'index'])->name('prices.index')->middleware('can:items.prices');
    Route::post('/prices', [\App\Http\Controllers\PriceUpdateController::class, 'apply'])->name('prices.apply')->middleware('can:items.prices');
    Route::get('/labels', [\App\Http\Controllers\LabelController::class, 'create'])->name('labels.create')->middleware('can:inventory.view');
    Route::post('/labels/print', [\App\Http\Controllers\LabelController::class, 'print'])->name('labels.print')->middleware('can:inventory.view');
    Route::post('/items/quick', [ItemController::class, 'quickStore'])->name('items.quick-store')->middleware('can:items.manage');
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
    Route::get('/stock-count/template', [\App\Http\Controllers\StockCountImportController::class, 'template'])->name('stock-count.template')->middleware('can:stock.adjust');
    Route::post('/stock-count/import', [\App\Http\Controllers\StockCountImportController::class, 'import'])->name('stock-count.import')->middleware('can:stock.adjust');
    Route::get('/stock-docs', [StockDocumentController::class, 'index'])->name('stock-docs.index')->middleware('can:inventory.view');
    Route::get('/stock-docs/new/{type}', [StockDocumentController::class, 'create'])->name('stock-docs.create');
    Route::post('/stock-docs/new/{type}', [StockDocumentController::class, 'store'])->name('stock-docs.store');
    Route::get('/stock-docs/{doc}', [StockDocumentController::class, 'show'])->name('stock-docs.show')->middleware('can:inventory.view');
    Route::get('/reports/stock', StockReportController::class)->name('reports.stock')->middleware('can:reports.stock');
    Route::get('/reports/item-ledger', ItemLedgerController::class)->name('reports.item-ledger')->middleware('can:inventory.view');

    // المشتريات والموردون
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index')->middleware('can:suppliers.view');
    Route::middleware('can:suppliers.manage')->group(function () {
        Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
    });
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show')->middleware('can:suppliers.view');

    Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index')->middleware('can:purchases.view');
    Route::get('/purchases/new/{kind}', [PurchaseController::class, 'create'])->name('purchases.create');
    Route::post('/purchases/new/{kind}', [PurchaseController::class, 'store'])->name('purchases.store');
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show')->middleware('can:purchases.view');
    Route::middleware('can:purchases.import')->group(function () {
        Route::post('/purchases/{purchase}/costs', [PurchaseController::class, 'storeCost'])->name('purchases.costs.store');
        Route::get('/purchases/{purchase}/receive', [PurchaseController::class, 'receiveForm'])->name('purchases.receive');
        Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive.store');
    });

    Route::middleware('can:purchases.return')->group(function () {
        Route::get('/purchase-returns/create', [PurchaseReturnController::class, 'create'])->name('purchase-returns.create');
        Route::get('/purchase-returns/lookup', [PurchaseReturnController::class, 'lookup'])->name('purchase-returns.lookup');
        Route::post('/purchase-returns', [PurchaseReturnController::class, 'store'])->name('purchase-returns.store');
    });
    Route::post('/purchases/{purchase}/cancel', [PurchaseReturnController::class, 'cancel'])->name('purchases.cancel')->middleware('can:purchases.cancel');
    Route::middleware('can:purchases.request')->group(function () {
        Route::get('/shortages', [\App\Http\Controllers\PurchaseRequestController::class, 'shortages'])->name('shortages.index');
        Route::get('/purchase-requests', [\App\Http\Controllers\PurchaseRequestController::class, 'index'])->name('purchase-requests.index');
        Route::get('/purchase-requests/new', [\App\Http\Controllers\PurchaseRequestController::class, 'create'])->name('purchase-requests.create');
        Route::post('/purchase-requests', [\App\Http\Controllers\PurchaseRequestController::class, 'store'])->name('purchase-requests.store');
        Route::get('/purchase-requests/{pr}', [\App\Http\Controllers\PurchaseRequestController::class, 'show'])->name('purchase-requests.show');
        Route::get('/purchase-requests/{pr}/edit', [\App\Http\Controllers\PurchaseRequestController::class, 'edit'])->name('purchase-requests.edit');
        Route::put('/purchase-requests/{pr}', [\App\Http\Controllers\PurchaseRequestController::class, 'update'])->name('purchase-requests.update');
        Route::post('/purchase-requests/{pr}/status', [\App\Http\Controllers\PurchaseRequestController::class, 'status'])->name('purchase-requests.status');
    });
    Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])->name('purchase-returns.index')->middleware('can:purchases.view');
    Route::get('/purchase-returns/{return}', [PurchaseReturnController::class, 'show'])->name('purchase-returns.show')->middleware('can:purchases.view');

    // المرحلة 4: المبيعات والعملاء
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index')->middleware('can:customers.view');
    Route::get('/customers/search', [CustomerController::class, 'search'])->name('customers.search')->middleware('can:customers.view');
    Route::middleware('can:customers.manage')->group(function () {
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    });
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->middleware('can:customers.view');

    Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
    Route::get('/sales/new/{kind}', [SalesController::class, 'create'])->name('sales.create');
    Route::get('/sales/offline-data', [\App\Http\Controllers\OfflineSalesController::class, 'data'])->name('offline.data');
    Route::post('/sales/sync', [\App\Http\Controllers\OfflineSalesController::class, 'sync'])->name('offline.sync');
    Route::middleware('can:shifts.manage')->group(function () {
        Route::get('/offline-sales', [\App\Http\Controllers\OfflineSalesController::class, 'index'])->name('offline.index');
        Route::post('/offline-sales/{failure}/retry', [\App\Http\Controllers\OfflineSalesController::class, 'retry'])->name('offline.retry');
        Route::post('/offline-sales/{failure}/dismiss', [\App\Http\Controllers\OfflineSalesController::class, 'dismiss'])->name('offline.dismiss');
    });
    Route::post('/sales/new/{kind}', [SalesController::class, 'store'])->name('sales.store');
    Route::get('/sales/{sale}', [SalesController::class, 'show'])->name('sales.show');
    Route::get('/sales/{sale}/receipt', [SalesController::class, 'receipt'])->name('sales.receipt');

    Route::middleware('can:sales.return')->group(function () {
        Route::get('/sales-returns/create', [SalesReturnController::class, 'create'])->name('sales-returns.create');
        Route::get('/sales-returns/lookup', [SalesReturnController::class, 'lookup'])->name('sales-returns.lookup');
        Route::post('/sales-returns', [SalesReturnController::class, 'store'])->name('sales-returns.store');
    });
    Route::middleware('can:stock.adjust')->group(function () {
        Route::get('/defective', [\App\Http\Controllers\DefectiveController::class, 'index'])->name('defective.index');
        Route::post('/defective/{line}', [\App\Http\Controllers\DefectiveController::class, 'decide'])->name('defective.decide');
    });
    Route::get('/warranties', [\App\Http\Controllers\WarrantyController::class, 'index'])->name('warranties.index')->middleware('can:warranties.view');
    Route::get('/sales-returns', [SalesReturnController::class, 'index'])->name('sales-returns.index')->middleware('can:sales.view');
    Route::get('/sales-returns/{return}', [SalesReturnController::class, 'show'])->name('sales-returns.show')->middleware('can:sales.view');

    Route::get('/customer-receipts', [CustomerReceiptController::class, 'index'])->name('customer-receipts.index')->middleware('can:customers.view');
    Route::middleware('can:customer_receipts.create')->group(function () {
        Route::get('/customer-receipts/create', [CustomerReceiptController::class, 'create'])->name('customer-receipts.create');
        Route::post('/customer-receipts', [CustomerReceiptController::class, 'store'])->name('customer-receipts.store');
    });
    Route::get('/customer-receipts/{receipt}', [CustomerReceiptController::class, 'show'])->name('customer-receipts.show')->middleware('can:customers.view');

    Route::middleware('can:reports.sales')->group(function () {
        Route::get('/reports/customer-aging', [SalesReportController::class, 'aging'])->name('reports.customer-aging');
        Route::get('/reports/sales', [SalesReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/profit', [\App\Http\Controllers\ProfitReportController::class, 'profit'])->name('reports.profit');
        Route::get('/reports/item-sales', [\App\Http\Controllers\ProfitReportController::class, 'itemSales'])->name('reports.item-sales');
    });

    Route::get('/supplier-payments', [SupplierPaymentController::class, 'index'])->name('supplier-payments.index')->middleware('can:suppliers.view');
    Route::middleware('can:supplier_payments.create')->group(function () {
        Route::get('/supplier-payments/create', [SupplierPaymentController::class, 'create'])->name('supplier-payments.create');
        Route::post('/supplier-payments', [SupplierPaymentController::class, 'store'])->name('supplier-payments.store');
    });
    Route::get('/supplier-payments/{payment}', [SupplierPaymentController::class, 'show'])->name('supplier-payments.show')->middleware('can:suppliers.view');

    Route::middleware('can:currency.exchange')->group(function () {
        Route::get('/currency', [CurrencyExchangeController::class, 'index'])->name('currency.index');
        Route::get('/currency/create', [CurrencyExchangeController::class, 'create'])->name('currency.create');
        Route::post('/currency', [CurrencyExchangeController::class, 'store'])->name('currency.store');
        Route::get('/currency/{exchange}', [CurrencyExchangeController::class, 'show'])->name('currency.show');
        Route::post('/currency/{exchange}/receive', [CurrencyExchangeController::class, 'receive'])->name('currency.receive');
    });

    Route::middleware('can:reports.purchases')->group(function () {
        Route::get('/reports/supplier-aging', [PurchaseReportController::class, 'aging'])->name('reports.supplier-aging');
        Route::get('/reports/purchases', [PurchaseReportController::class, 'purchases'])->name('reports.purchases');
    });
    // المرحلة 5: الموظفون والورديات والعمولات
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index')->middleware('can:employees.view');
    Route::middleware('can:employees.manage')->group(function () {
        Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::get('/commission-rules', [CommissionRuleController::class, 'index'])->name('commission-rules.index');
        Route::post('/commission-rules', [CommissionRuleController::class, 'store'])->name('commission-rules.store');
        Route::put('/commission-rules/{rule}', [CommissionRuleController::class, 'update'])->name('commission-rules.update');
    });
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show')->middleware('can:employees.view');

    Route::middleware('can:shifts.close')->group(function () {
        Route::get('/shift', [ShiftController::class, 'current'])->name('shifts.current');
        Route::post('/shift/open', [ShiftController::class, 'open'])->name('shifts.open');
    });
    // القيد الافتتاحي من إكسل
    Route::middleware('can:journal.create')->group(function () {
        Route::get('/opening-import', [\App\Http\Controllers\OpeningImportController::class, 'create'])->name('opening-import.create');
        Route::get('/opening-import/template', [\App\Http\Controllers\OpeningImportController::class, 'template'])->name('opening-import.template');
        Route::post('/opening-import/preview', [\App\Http\Controllers\OpeningImportController::class, 'preview'])->name('opening-import.preview');
        Route::get('/opening-import/preview', fn () => redirect()->route('opening-import.create')); // تحديث الصفحة أو الرجوع إليها
        Route::post('/opening-import', [\App\Http\Controllers\OpeningImportController::class, 'store'])->name('opening-import.store');
    });

    // متابعة أجهزة الصيانة
    Route::middleware('can:maintenance.receive')->group(function () {
        Route::get('/maintenance/create', [\App\Http\Controllers\MaintenanceController::class, 'create'])->name('maintenance.create');
        Route::post('/maintenance', [\App\Http\Controllers\MaintenanceController::class, 'store'])->name('maintenance.store');
        Route::post('/maintenance/{job}/deliver', [\App\Http\Controllers\MaintenanceController::class, 'deliver'])->name('maintenance.deliver');
        Route::post('/maintenance/{job}/close', [\App\Http\Controllers\MaintenanceController::class, 'close'])->name('maintenance.close');
    });
    Route::middleware('can:maintenance.view')->group(function () {
        Route::get('/maintenance', [\App\Http\Controllers\MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::get('/maintenance/{job}', [\App\Http\Controllers\MaintenanceController::class, 'show'])->name('maintenance.show');
        Route::get('/maintenance/{job}/receipt', [\App\Http\Controllers\MaintenanceController::class, 'receipt'])->name('maintenance.receipt');
        Route::post('/maintenance/{job}/status', [\App\Http\Controllers\MaintenanceController::class, 'update'])->name('maintenance.update');
    });

    // التوصيل
    Route::middleware('can:delivery.manage')->group(function () {
        Route::get('/delivery', [\App\Http\Controllers\DeliveryController::class, 'index'])->name('delivery.index');
        Route::post('/delivery/{order}/delivered', [\App\Http\Controllers\DeliveryController::class, 'delivered'])->name('delivery.delivered');
        Route::get('/delivery-companies', [\App\Http\Controllers\DeliveryController::class, 'companies'])->name('delivery-companies.index');
        Route::post('/delivery-companies', [\App\Http\Controllers\DeliveryController::class, 'storeCompany'])->name('delivery-companies.store');
        Route::put('/delivery-companies/{company}', [\App\Http\Controllers\DeliveryController::class, 'updateCompany'])->name('delivery-companies.update');
    });
    Route::middleware('can:delivery.settle')->group(function () {
        Route::get('/delivery-collect', [\App\Http\Controllers\DeliveryController::class, 'collect'])->name('delivery.collect');
        Route::post('/delivery-collect/{company}', [\App\Http\Controllers\DeliveryController::class, 'settle'])->name('delivery.settle');
        Route::get('/delivery-settlements/{settlement}', [\App\Http\Controllers\DeliveryController::class, 'settlement'])->name('delivery.settlements.show');
        Route::post('/delivery/{order}/return', [\App\Http\Controllers\DeliveryController::class, 'returnOrder'])->name('delivery.return');
    });

    Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
    Route::get('/shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
    Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close')->middleware('can:shifts.manage');
    Route::post('/shifts/{shift}/adjust', [ShiftController::class, 'adjust'])->name('shifts.adjust')->middleware('can:shifts.manage');
    Route::post('/shifts/{shift}/submit', [ShiftController::class, 'submit'])->name('shifts.submit');
    // المرحلة 6: الخزينة والمصروفات، المرتبات، الإقفال، القوائم المالية والتحليلات
    Route::middleware('can:custody.manage')->group(function () {
        Route::get('/custody', [\App\Http\Controllers\CustodyController::class, 'index'])->name('custody.index');
        Route::post('/custody', [\App\Http\Controllers\CustodyController::class, 'store'])->name('custody.store');
        Route::get('/custody/{account}', [\App\Http\Controllers\CustodyController::class, 'show'])->name('custody.show');
        Route::post('/custody/{account}/{type}', [\App\Http\Controllers\CustodyController::class, 'move'])->name('custody.move');
    });
    // المرفقات: الصلاحية تُفحص على المستند نفسه داخل المتحكم
    Route::post('/attachments/{type}/{id}', [\App\Http\Controllers\AttachmentController::class, 'store'])->name('attachments.store')->whereNumber('id')->middleware('throttle:60,1');
    Route::get('/attachments/{attachment}', [\App\Http\Controllers\AttachmentController::class, 'show'])->name('attachments.show');
    Route::delete('/attachments/{attachment}', [\App\Http\Controllers\AttachmentController::class, 'destroy'])->name('attachments.destroy');
    Route::get('/vouchers', [VoucherController::class, 'index'])->name('vouchers.index')->middleware('can:vouchers.view');
    Route::get('/vouchers/new/{type}', [VoucherController::class, 'create'])->name('vouchers.create');
    Route::post('/vouchers/new/{type}', [VoucherController::class, 'store'])->name('vouchers.store');
    Route::get('/vouchers/{voucher}', [VoucherController::class, 'show'])->name('vouchers.show')->middleware('can:vouchers.view');

    Route::middleware('can:payroll.manage')->group(function () {
        Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
        Route::get('/payroll/{payroll}/slips', [PayrollController::class, 'slips'])->name('payroll.slips');
        Route::post('/payroll', [PayrollController::class, 'store'])->name('payroll.store');
        Route::get('/payroll/{payroll}', [PayrollController::class, 'show'])->name('payroll.show');
        Route::put('/payroll/{payroll}', [PayrollController::class, 'update'])->name('payroll.update');
        Route::post('/payroll/{payroll}/post', [PayrollController::class, 'post'])->name('payroll.post');
        Route::delete('/payroll/{payroll}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
    });
    Route::middleware('can:assets.manage')->group(function () {
        Route::get('/assets', [\App\Http\Controllers\FixedAssetController::class, 'index'])->name('assets.index');
        Route::get('/assets/new', [\App\Http\Controllers\FixedAssetController::class, 'create'])->name('assets.create');
        Route::post('/assets', [\App\Http\Controllers\FixedAssetController::class, 'store'])->name('assets.store');
        Route::post('/assets/{asset}/opening-accumulated', [\App\Http\Controllers\FixedAssetController::class, 'openingAccumulated'])->name('assets.opening-accum');
        Route::get('/asset-categories', [\App\Http\Controllers\FixedAssetController::class, 'categories'])->name('asset-categories.index');
        Route::post('/asset-categories', [\App\Http\Controllers\FixedAssetController::class, 'storeCategory'])->name('asset-categories.store');
        Route::put('/asset-categories/{category}', [\App\Http\Controllers\FixedAssetController::class, 'updateCategory'])->name('asset-categories.update');
    });
    Route::middleware('can:assets.depreciate')->group(function () {
        Route::get('/depreciation', [\App\Http\Controllers\FixedAssetController::class, 'depreciation'])->name('depreciation.index');
        Route::post('/depreciation', [\App\Http\Controllers\FixedAssetController::class, 'runDepreciation'])->name('depreciation.run');
        Route::delete('/depreciation/{run}', [\App\Http\Controllers\FixedAssetController::class, 'cancelRun'])->name('depreciation.cancel');
    });
    Route::middleware('can:bank.reconcile')->group(function () {
        Route::get('/bank-recs', [\App\Http\Controllers\BankReconciliationController::class, 'index'])->name('bank-recs.index');
        Route::post('/bank-recs', [\App\Http\Controllers\BankReconciliationController::class, 'store'])->name('bank-recs.store');
        Route::get('/bank-recs/{rec}', [\App\Http\Controllers\BankReconciliationController::class, 'show'])->name('bank-recs.show');
        Route::put('/bank-recs/{rec}', [\App\Http\Controllers\BankReconciliationController::class, 'update'])->name('bank-recs.update');
        Route::delete('/bank-recs/{rec}', [\App\Http\Controllers\BankReconciliationController::class, 'destroy'])->name('bank-recs.destroy');
    });
    Route::get('/card-settlements', [\App\Http\Controllers\CardSettlementController::class, 'index'])->name('card-settlements.index')->middleware('can:cards.settle');
    Route::post('/card-settlements', [\App\Http\Controllers\CardSettlementController::class, 'store'])->name('card-settlements.store')->middleware('can:cards.settle');

    Route::get('/attendance', [\App\Http\Controllers\AttendanceController::class, 'index'])->name('attendance.index')->middleware('can:attendance.manage');
    Route::post('/attendance', [\App\Http\Controllers\AttendanceController::class, 'store'])->name('attendance.store')->middleware('can:attendance.manage');
    Route::post('/attendance/punch', [\App\Http\Controllers\AttendanceController::class, 'punch'])->name('attendance.punch');

    Route::get('/closing', [ClosingController::class, 'index'])->name('closing.index');
    Route::post('/closing/revalue', [ClosingController::class, 'revalue'])->name('closing.revalue')->middleware('can:fx.revalue');
    Route::post('/closing/lock', [ClosingController::class, 'lock'])->name('closing.lock')->middleware('can:period.close');
    Route::post('/closing/years/{year}', [ClosingController::class, 'closeYear'])->name('closing.year')->middleware('can:period.close');

    Route::middleware('can:reports.financial')->group(function () {
        Route::get('/reports/income', [FinanceReportController::class, 'income'])->name('reports.income');
        Route::get('/reports/balance-sheet', [FinanceReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
    });
    Route::get('/reports/expenses', [FinanceReportController::class, 'expenses'])->name('reports.expenses')->middleware('can:reports.expenses');
    Route::get('/reports/payroll', [FinanceReportController::class, 'payroll'])->name('reports.payroll')->middleware('can:reports.payroll');
    Route::get('/reports/staff', [FinanceReportController::class, 'staff'])->name('reports.staff')->middleware('can:reports.staff');
    Route::get('/reports/analytics', [FinanceReportController::class, 'analytics'])->name('reports.analytics')->middleware('can:reports.analytics');
});
