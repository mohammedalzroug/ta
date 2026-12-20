<?php

// الصفحات التي يظهر فيها زر «تصدير Excel / PDF» (أسماء المسارات، تقبل *).
return [
    'routes' => [
        'reports.*',
        'accounts.index',
        'journal.index', 'journal.show',
        'shortages.index', 'purchase-requests.index', 'purchase-requests.show',
        'sales.show', 'sales-returns.show', 'customer-receipts.show',
        'purchases.show', 'purchase-returns.show', 'supplier-payments.show',
        'customers.show', 'suppliers.show',
        'vouchers.show', 'payroll.show', 'stock-docs.show', 'shifts.show',
        'currency.show', 'delivery.settlements.show', 'maintenance.show',
        'items.index', 'customers.index', 'suppliers.index', 'employees.index',
        'sales.index', 'purchases.index', 'vouchers.index',
        'assets.index', 'bank-recs.show', 'integrity.index', 'warranties.index', 'custody.*',
    ],
];
