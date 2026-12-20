<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** البيانات الأساسية اللازمة لتشغيل المنظومة (تُستخدم في التجربة والسيرفر) */
class BaseSeeder extends Seeder
{
    public function run(): void
    {
        Currency::updateOrCreate(['code' => 'LYD'], ['name' => 'دينار ليبي', 'symbol' => 'د.ل', 'decimals' => 3, 'is_base' => true]);
        Currency::updateOrCreate(['code' => 'USD'], ['name' => 'دولار أمريكي', 'symbol' => '$', 'decimals' => 2, 'is_base' => false]);

        $new = [];
        foreach (Permission::definitions() as $group => $items) {
            foreach ($items as $key => $name) {
                $perm = Permission::updateOrCreate(['key' => $key], ['name' => $name, 'group' => $group]);
                if ($perm->wasRecentlyCreated) {
                    $new[] = $key;
                }
            }
        }

        $roles = [
            'admin' => ['المدير العام', []],
            'accountant' => ['محاسب', [
                'branches.all', 'rates.manage', 'audit.view', 'accounts.view', 'accounts.manage',
                'journal.view', 'journal.create', 'journal.reverse', 'reports.ledger', 'reports.trial_balance',
                'inventory.view', 'inventory.costs', 'items.manage', 'warehouses.manage', 'stock.opening', 'stock.adjust',
                'stock.transfer', 'reports.stock',
                'suppliers.view', 'suppliers.manage', 'purchases.view', 'purchases.local', 'purchases.import', 'purchases.return', 'purchases.cancel', 'purchases.request',
                'supplier_payments.create', 'currency.exchange', 'reports.purchases',
                'customers.view', 'customers.manage', 'sales.view', 'sales.review_shift', 'sales.pos', 'sales.wholesale', 'sales.price_edit', 'sales.usd',
                'sales.credit_override', 'sales.return', 'warranties.view', 'customer_receipts.create', 'reports.sales',
                'sales.services', 'shifts.close', 'shifts.manage', 'employees.view', 'employees.manage', 'reports.staff',
                'vouchers.view', 'vouchers.payment', 'vouchers.receipt', 'vouchers.transfer', 'custody.manage', 'reports.expenses',
                'payroll.advances', 'payroll.manage', 'payroll.pay', 'attendance.manage', 'reports.payroll', 'fx.revalue', 'reports.financial', 'reports.analytics',
                'items.prices', 'cards.settle', 'bank.reconcile', 'assets.manage', 'assets.depreciate',
                'maintenance.view', 'maintenance.receive', 'maintenance.work', 'delivery.manage', 'delivery.settle',
            ]],
            'purchaser' => ['مسؤول مشتريات', [
                'inventory.view', 'inventory.costs', 'reports.stock', 'items.manage',
                'suppliers.view', 'suppliers.manage', 'purchases.view', 'purchases.local', 'purchases.import', 'purchases.return', 'purchases.request', 'reports.purchases',
            ]],
            // موظف المبيعات: نقطة البيع والعملاء وديونهم، وتصفح فواتير فرعه للمراجعة (قراءة فقط)
            'cashier' => ['كاشير', ['customers.view', 'customers.manage', 'warranties.view', 'sales.browse', 'sales.pos', 'sales.usd', 'sales.services', 'shifts.close', 'maintenance.view', 'maintenance.receive', 'delivery.manage']],
            'wholesale' => ['بائع جملة', ['customers.view', 'customers.manage', 'warranties.view', 'sales.browse', 'sales.pos', 'sales.wholesale', 'sales.price_edit', 'sales.usd', 'shifts.close', 'delivery.manage']],
            // الفني يبيع خدماته من نقطة البيع ويقفل ورديته
            'technician' => ['فني صيانة', ['customers.view', 'warranties.view', 'sales.pos', 'sales.services', 'shifts.close', 'maintenance.view', 'maintenance.receive', 'maintenance.work']],
        ];
        foreach ($roles as $key => [$name, $perms]) {
            $role = Role::updateOrCreate(['key' => $key], ['name' => $name, 'is_system' => true]);
            if ($perms && ! $role->permissions()->exists()) {
                $role->permissions()->sync(Permission::whereIn('key', $perms)->pluck('id'));
            } elseif ($added = array_intersect($perms, $new)) {
                // عند التحديث لمرحلة جديدة: تُضاف صلاحياتها الجديدة للأدوار الأساسية دون المساس بتعديلاتك
                $role->permissions()->syncWithoutDetaching(Permission::whereIn('key', $added)->pluck('id'));
            }
        }

        foreach ([
            'company_name' => 'اسم الشركة',
            'company_phone' => '',
            'default_valuation_method' => 'average',
            'card_fee_rate' => '1',
            'price_round' => '5',
            'locked_until' => '',
        ] as $key => $value) {
            if (Setting::get($key) === null) {
                Setting::put($key, $value);
            }
        }

        $year = (int) now()->format('Y');
        foreach ([$year, $year + 1] as $y) {
            FiscalYear::firstOrCreate(['name' => (string) $y], [
                'start_date' => "{$y}-01-01",
                'end_date' => "{$y}-12-31",
                'status' => 'open',
                'valuation_method' => Setting::get('default_valuation_method', 'average'),
            ]);
        }

        $this->call(ChartOfAccountsSeeder::class);
        app(\App\Services\Finance\FixedAssetService::class)->seedDefaults();
    }
}
