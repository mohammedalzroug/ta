<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/** بيانات وهمية للنسخة التجريبية فقط — لا تُستخدم على السيرفر الحقيقي */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = app(AccountService::class);
        $main = Branch::updateOrCreate(['code' => 'B1'], ['name' => 'الفرع الرئيسي', 'address' => 'طرابلس — شارع عمر المختار', 'phone' => '0910000001']);
        $second = Branch::updateOrCreate(['code' => 'B2'], ['name' => 'الفرع الثاني', 'address' => 'طرابلس — قرجي', 'phone' => '0920000002']);
        $accounts->ensureBranchAccounts($main);
        $accounts->ensureBranchAccounts($second);
        $wMain = \App\Models\Warehouse::ensureDefaultFor($main);
        $wSecond = \App\Models\Warehouse::ensureDefaultFor($second);

        $role = fn ($key) => Role::where('key', $key)->value('id');
        $admin = User::updateOrCreate(['username' => 'admin'], ['name' => 'المدير', 'password' => 'admin123', 'role_id' => $role('admin'), 'branch_id' => null]);
        User::updateOrCreate(['username' => 'accountant'], ['name' => 'المحاسب', 'password' => '123456', 'role_id' => $role('accountant'), 'branch_id' => null]);
        User::updateOrCreate(['username' => 'cashier1'], ['name' => 'كاشير الفرع الرئيسي', 'password' => '123456', 'role_id' => $role('cashier'), 'branch_id' => $main->id]);
        User::updateOrCreate(['username' => 'cashier2'], ['name' => 'كاشير الفرع الثاني', 'password' => '123456', 'role_id' => $role('cashier'), 'branch_id' => $second->id]);

        // أسعار صرف وهمية لآخر 30 يوماً
        for ($i = 30; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $rate = round(7.20 + sin($i / 4) * 0.15 + (30 - $i) * 0.004, 2);
            ExchangeRate::updateOrCreate(['currency_code' => 'USD', 'rate_date' => $date], ['rate' => $rate, 'created_by' => $admin->id]);
        }

        if (\App\Models\JournalEntry::exists()) {
            return;
        }
        Auth::login($admin);
        $journal = app(JournalService::class);
        $d = fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString();
        $rate = fn (int $daysAgo) => ExchangeRate::rateFor('USD', $d($daysAgo));

        $journal->post([
            'entry_date' => $d(28), 'description' => 'إيداع رأس المال (بيانات تجريبية)', 'branch_id' => $main->id,
            'lines' => [
                ['account' => "cash_lyd.branch.{$main->id}", 'debit' => 30000],
                ['account' => "cash_lyd.branch.{$second->id}", 'debit' => 15000, 'branch_id' => $second->id],
                ['account' => 'usd_safe', 'fx_debit' => 5000, 'fx_rate' => $rate(28)],
                ['account' => '110301', 'debit' => 20000],
                ['account' => 'capital', 'credit' => 65000 + round(5000 * $rate(28), 3)],
            ],
        ]);
        $journal->post([
            'entry_date' => $d(20), 'description' => 'دفع دينار للصراف لشراء 2000 دولار', 'branch_id' => $main->id,
            'lines' => [
                ['account' => 'fx_purchase_clearing', 'debit' => round(2000 * $rate(20), 3)],
                ['account' => "cash_lyd.branch.{$main->id}", 'credit' => round(2000 * $rate(20), 3)],
            ],
        ]);
        $journal->post([
            'entry_date' => $d(19), 'description' => 'استلام 2000 دولار من الصراف', 'branch_id' => $main->id,
            'lines' => [
                ['account' => 'usd_safe', 'fx_debit' => 2000, 'fx_rate' => $rate(20)],
                ['account' => 'fx_purchase_clearing', 'credit' => round(2000 * $rate(20), 3)],
            ],
        ]);
        foreach ([[$main, 15, 'exp_rent', 2500, 'إيجار شهر الفرع الرئيسي'], [$second, 15, 'exp_rent', 1800, 'إيجار شهر الفرع الثاني'],
            [$main, 10, 'exp_utilities', 320.5, 'فاتورة كهرباء'], [$second, 7, 'exp_telecom', 150, 'اشتراك إنترنت'],
            [$main, 3, 'exp_misc', 75.25, 'أدوات نظافة وضيافة']] as [$branch, $ago, $exp, $amount, $desc]) {
            $journal->post([
                'entry_date' => $d($ago), 'description' => $desc, 'branch_id' => $branch->id,
                'lines' => [
                    ['account' => $exp, 'debit' => $amount],
                    ['account' => "cash_lyd.branch.{$branch->id}", 'credit' => $amount],
                ],
            ]);
        }
        $journal->post([
            'entry_date' => $d(5), 'description' => 'تحويل نقدية من الفرع الرئيسي للفرع الثاني', 'branch_id' => $main->id,
            'lines' => [
                ['account' => "cash_lyd.branch.{$second->id}", 'debit' => 3000],
                ['account' => "cash_lyd.branch.{$main->id}", 'credit' => 3000],
            ],
        ]);

        $this->seedInventory($wMain, $wSecond, $d);
        Auth::logout();
    }

    private function seedInventory(\App\Models\Warehouse $wMain, \App\Models\Warehouse $wSecond, callable $d): void
    {
        $cats = [];
        foreach (['هواتف ذكية', 'شواحن وكوابل', 'سماعات', 'كفرات وحمايات', 'قطع غيار', 'إكسسوارات'] as $i => $name) {
            $cats[$name] = \App\Models\ItemCategory::create(['name' => $name, 'sort' => $i + 1])->id;
        }
        // [القسم، الاسم، الباركود، سعر البيع، سعر الجملة، حد الطلب، قطعة غيار، IMEI، كمية الرئيسي، كمية الثاني، التكلفة]
        $items = [
            ['هواتف ذكية', 'سامسونج Galaxy A15 — 128GB', '8806095300001', 1150, 1080, 3, false, true, 8, 4, 940],
            ['هواتف ذكية', 'سامسونج Galaxy A55 — 256GB', '8806095300002', 2350, 2250, 2, false, true, 4, 2, 2010],
            ['هواتف ذكية', 'شاومي Redmi Note 13 — 128GB', '6941812700003', 1050, 990, 3, false, true, 10, 5, 860],
            ['هواتف ذكية', 'آيفون 15 — 128GB', '1942539400004', 5200, 5050, 1, false, true, 3, 1, 4650],
            ['شواحن وكوابل', 'شاحن سريع 25W Type-C', '6970000000005', 45, 35, 10, false, false, 40, 25, 22.5],
            ['شواحن وكوابل', 'كابل Type-C إلى Type-C — 1م', '6970000000006', 20, 14, 20, false, false, 80, 50, 7.75],
            ['شواحن وكوابل', 'كابل لايتننغ أصلي', '6970000000007', 35, 28, 10, false, false, 30, 15, 18],
            ['سماعات', 'سماعة بلوتوث لاسلكية', '6970000000008', 85, 70, 5, false, false, 20, 10, 48],
            ['سماعات', 'سماعة سلكية 3.5مم', '6970000000009', 15, 10, 10, false, false, 50, 30, 5.5],
            ['كفرات وحمايات', 'كفر سيليكون A15', '6970000000010', 15, 10, 10, false, false, 60, 30, 4],
            ['كفرات وحمايات', 'حماية شاشة زجاج 9H', '6970000000011', 10, 6, 20, false, false, 150, 80, 1.8],
            ['قطع غيار', 'شاشة A15 أصلية', '6970000000012', 220, null, 2, true, false, 6, 2, 150],
            ['قطع غيار', 'بطارية آيفون 11', '6970000000013', 140, null, 2, true, false, 5, 2, 85],
            ['قطع غيار', 'منفذ شحن Type-C', '6970000000014', 45, null, 5, true, false, 15, 5, 12],
            ['إكسسوارات', 'باور بنك 10000mAh', '6970000000015', 95, 80, 5, false, false, 12, 6, 61],
            ['إكسسوارات', 'حامل هاتف للسيارة', '6970000000016', 30, 22, 5, false, false, 3, 2, 14],
        ];
        $docs = app(\App\Services\Inventory\StockDocumentService::class);
        $openMain = [];
        $openSecond = [];
        foreach ($items as $n => [$cat, $name, $barcode, $price, $wholesale, $min, $spare, $imei, $q1, $q2, $cost]) {
            $item = \App\Models\Item::create([
                'code' => 'P'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT), 'name' => $name, 'category_id' => $cats[$cat],
                'barcode' => $barcode, 'sale_price' => $price, 'wholesale_price' => $wholesale, 'min_qty' => $min,
                'is_spare_part' => $spare, 'track_imei' => $imei,
            ]);
            $openMain[] = ['item_id' => $item->id, 'qty' => $q1, 'unit_cost' => (string) $cost];
            $openSecond[] = ['item_id' => $item->id, 'qty' => $q2, 'unit_cost' => (string) $cost];
        }
        $docs->postOpening(['doc_date' => $d(27), 'warehouse_id' => $wMain->id, 'notes' => 'جرد بداية العمل بالمنظومة', 'lines' => $openMain]);
        $docs->postOpening(['doc_date' => $d(27), 'warehouse_id' => $wSecond->id, 'notes' => 'جرد بداية العمل بالمنظومة', 'lines' => $openSecond]);

        $byCode = fn ($code) => \App\Models\Item::where('code', $code)->value('id');
        $docs->postTransfer(['doc_date' => $d(12), 'warehouse_id' => $wMain->id, 'to_warehouse_id' => $wSecond->id, 'notes' => 'تعزيز رصيد الفرع الثاني',
            'lines' => [['item_id' => $byCode('P00003'), 'qty' => 3], ['item_id' => $byCode('P00005'), 'qty' => 10]]]);
        $docs->postAdjustment(['doc_date' => $d(2), 'warehouse_id' => $wMain->id, 'notes' => 'جرد شهري — الإكسسوارات',
            'lines' => [['item_id' => $byCode('P00010'), 'counted_qty' => 58], ['item_id' => $byCode('P00011'), 'counted_qty' => 153], ['item_id' => $byCode('P00009'), 'counted_qty' => 50]]]);
    }
}
