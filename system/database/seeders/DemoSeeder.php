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
        User::updateOrCreate(['username' => 'purchaser1'], ['name' => 'مشتريات الفرع الرئيسي', 'password' => '123456', 'role_id' => $role('purchaser'), 'branch_id' => $main->id]);
        User::updateOrCreate(['username' => 'wholesale1'], ['name' => 'بائع الجملة', 'password' => '123456', 'role_id' => $role('wholesale'), 'branch_id' => $main->id]);
        User::updateOrCreate(['username' => 'cashier2'], ['name' => 'كاشير الفرع الثاني', 'password' => '123456', 'role_id' => $role('cashier'), 'branch_id' => $second->id]);
        User::updateOrCreate(['username' => 'tech1'], ['name' => 'فني الصيانة', 'password' => '123456', 'role_id' => $role('technician'), 'branch_id' => $main->id]);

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
                ['account' => "cash_lyd.branch.{$main->id}", 'debit' => 80000],
                ['account' => "cash_lyd.branch.{$second->id}", 'debit' => 15000, 'branch_id' => $second->id],
                ['account' => 'usd_safe', 'fx_debit' => 5000, 'fx_rate' => $rate(28)],
                ['account' => '110301', 'debit' => 20000],
                ['account' => 'capital', 'credit' => 115000 + round(5000 * $rate(28), 3)],
            ],
        ]);
        $fx = app(\App\Services\Purchasing\CurrencyExchangeService::class);
        $cashMain = \App\Models\Account::where('system_key', "cash_lyd.branch.{$main->id}")->first();
        $safe = \App\Models\Account::bySystemKey('usd_safe');
        $ex = $fx->create(['exchange_date' => $d(20), 'exchanger' => 'صرافة الميدان', 'pay_account_id' => $cashMain->id, 'safe_account_id' => $safe->id,
            'usd_amount' => 2000, 'rate' => $rate(20)], $admin);
        $fx->receive($ex, ['received_date' => $d(18)], $admin);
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
        $this->seedPurchasing($admin, $main, $second, $wMain, $wSecond, $d, $rate);
        $this->seedSales($admin, $main, $second, $wMain, $wSecond, $d, $rate);
        $this->seedStaff($admin, $main, $second, $wMain);
        $this->seedFinance($admin, $main, $second, $d);
        $this->seedPhase8($admin, $main, $wMain);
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

    /** المرحلة 3: موردون، مشتريات محلية، استيراد مستلم وآخر في الطريق، سداد، شراء عملة معلّق */
    private function seedPurchasing(User $admin, Branch $main, Branch $second, \App\Models\Warehouse $wMain, \App\Models\Warehouse $wSecond, callable $d, callable $rate): void
    {
        $suppliers = app(\App\Services\Purchasing\SupplierService::class);
        $purchases = app(\App\Services\Purchasing\PurchaseService::class);
        $payments = app(\App\Services\Purchasing\SupplierPaymentService::class);
        $acc = fn ($key) => \App\Models\Account::where('system_key', $key)->orWhere('code', $key)->first()->id;
        $item = fn ($code) => \App\Models\Item::where('code', $code)->value('id');
        $cashMain = $acc("cash_lyd.branch.{$main->id}");
        $safe = $acc('usd_safe');

        $amal = $suppliers->create(['name' => 'شركة الأمل للهواتف', 'phone' => '0911234567', 'currency_code' => 'LYD', 'payment_days' => 30, 'address' => 'طرابلس — سوق الثلاثاء']);
        $noor = $suppliers->create(['name' => 'مؤسسة النور للإكسسوارات', 'phone' => '0925556677', 'currency_code' => 'LYD', 'payment_days' => 15,
            'opening_balance' => 1200, 'opening_date' => $d(27)]);
        $shenzhen = $suppliers->create(['name' => 'Shenzhen Mobile Trading Co.', 'phone' => '+8613800000000', 'currency_code' => 'USD', 'payment_days' => 45, 'address' => 'الصين — شنجن']);
        $suppliers->create(['name' => 'Dubai Phones LLC', 'phone' => '+971501234567', 'currency_code' => 'USD', 'payment_days' => 30,
            'opening_balance' => 800, 'opening_rate' => $rate(27), 'opening_date' => $d(27)]);

        // محلية آجل قديمة (متأخرة) — ومحلية آجل بتكلفة نقل — ونقدية في الفرعين
        $purchases->postLocal(['invoice_date' => $d(25), 'warehouse_id' => $wMain->id, 'payment_type' => 'credit', 'supplier_id' => $noor->id, 'supplier_ref' => 'N-4471',
            'lines' => [['item_id' => $item('P00005'), 'qty' => 30, 'unit_price' => 21], ['item_id' => $item('P00006'), 'qty' => 50, 'unit_price' => 7.5]]], $admin);
        $amalInv = $purchases->postLocal(['invoice_date' => $d(16), 'warehouse_id' => $wMain->id, 'payment_type' => 'credit', 'supplier_id' => $amal->id, 'supplier_ref' => 'AM-1029',
            'lines' => [['item_id' => $item('P00001'), 'qty' => 5, 'unit_price' => 935, 'imei' => '356789100000011, 356789100000029'], ['item_id' => $item('P00003'), 'qty' => 3, 'unit_price' => 850]],
            'costs' => [['description' => 'نقل من المورد', 'amount' => 40, 'pay_account_id' => $cashMain]]], $admin);
        $purchases->postLocal(['invoice_date' => $d(8), 'warehouse_id' => $wMain->id, 'payment_type' => 'cash', 'pay_account_id' => $cashMain, 'notes' => 'شراء من السوق',
            'lines' => [['item_id' => $item('P00011'), 'qty' => 20, 'unit_price' => 1.7], ['item_id' => $item('P00010'), 'qty' => 10, 'unit_price' => 3.8]]], $admin);
        $purchases->postLocal(['invoice_date' => $d(6), 'warehouse_id' => $wSecond->id, 'payment_type' => 'cash', 'pay_account_id' => $acc("cash_lyd.branch.{$second->id}"),
            'lines' => [['item_id' => $item('P00015'), 'qty' => 5, 'unit_price' => 60, 'sale_price' => 99]]], $admin);

        // استيراد: فاتورة → شحن من خزنة الدولار + جمرك وتخليص بالدينار → استلام
        $im = $purchases->createImport(['invoice_date' => $d(14), 'supplier_id' => $shenzhen->id, 'fx_rate' => $rate(14), 'warehouse_id' => $wMain->id, 'supplier_ref' => 'SZ-88213',
            'lines' => [['item_id' => $item('P00002'), 'qty' => 6, 'unit_price' => 270], ['item_id' => $item('P00003'), 'qty' => 10, 'unit_price' => 115], ['item_id' => $item('P00008'), 'qty' => 30, 'unit_price' => 6]]], $admin);
        $purchases->addCost($im, ['cost_date' => $d(12), 'description' => 'شحن جوي', 'currency_code' => 'USD', 'amount' => 180, 'pay_account_id' => $safe], $admin);
        $purchases->addCost($im->fresh(), ['cost_date' => $d(9), 'description' => 'جمرك', 'amount' => 350, 'pay_account_id' => $cashMain], $admin);
        $purchases->addCost($im->fresh(), ['cost_date' => $d(9), 'description' => 'تخليص', 'amount' => 150, 'pay_account_id' => $cashMain], $admin);
        $purchases->receive($im->fresh(), ['received_date' => $d(7), 'warehouse_id' => $wMain->id,
            'sale_prices' => [$im->lines->firstWhere('item_id', $item('P00002'))->id => 2300]], $admin);

        // استيراد ما زال في الطريق
        $transit = $purchases->createImport(['invoice_date' => $d(4), 'supplier_id' => $shenzhen->id, 'fx_rate' => $rate(4), 'warehouse_id' => $wMain->id, 'supplier_ref' => 'SZ-88390',
            'lines' => [['item_id' => $item('P00004'), 'qty' => 4, 'unit_price' => 640], ['item_id' => $item('P00001'), 'qty' => 10, 'unit_price' => 128]]], $admin);
        $purchases->addCost($transit, ['cost_date' => $d(3), 'description' => 'شحن جوي', 'currency_code' => 'USD', 'amount' => 120, 'pay_account_id' => $safe], $admin);

        // مردود: هاتف واحد معيب على فاتورة الأمل (يُخصم من حسابها، ونصيب النقل خسارة)
        app(\App\Services\Purchasing\PurchaseReturnService::class)->post(['purchase_invoice_id' => $amalInv->id, 'return_date' => $d(10), 'refund_type' => 'supplier', 'notes' => 'جهاز معيب — شاشة لا تعمل',
            'lines' => [['invoice_line_id' => $amalInv->lines->firstWhere('item_id', $item('P00003'))->id, 'qty' => 1]]], $admin);

        // استيراد أُلغي قبل الوصول (عكس الفاتورة وتكلفة الشحن)
        $dubai = \App\Models\Supplier::where('name', 'Dubai Phones LLC')->first();
        $cancelled = $purchases->createImport(['invoice_date' => $d(22), 'supplier_id' => $dubai->id, 'fx_rate' => $rate(22), 'warehouse_id' => $wMain->id, 'supplier_ref' => 'DP-551',
            'lines' => [['item_id' => $item('P00004'), 'qty' => 2, 'unit_price' => 650]]], $admin);
        $purchases->addCost($cancelled, ['cost_date' => $d(21), 'description' => 'حجز شحن', 'amount' => 60, 'pay_account_id' => $cashMain], $admin);
        $purchases->cancelImport($cancelled->fresh(), ['cancel_date' => $d(20), 'reason' => 'المورد لم يوفّر الكمية'], $admin);

        // سداد: دينار من الصندوق والمصرف، ودولار من الخزنة (تظهر فروقات الصرف)
        $payments->pay(['payment_date' => $d(5), 'supplier_id' => $amal->id, 'pay_account_id' => $cashMain, 'amount' => 2000, 'notes' => 'دفعة من الحساب'], $admin);
        $payments->pay(['payment_date' => $d(3), 'supplier_id' => $noor->id, 'pay_account_id' => $acc('110301'), 'amount' => 500], $admin);
        $payments->pay(['payment_date' => $d(5), 'supplier_id' => $shenzhen->id, 'pay_account_id' => $safe, 'amount' => 2000, 'notes' => 'تحويل للمورد'], $admin);

        // شراء دولار: دُفع الدينار ولم يُستلم الدولار بعد
        app(\App\Services\Purchasing\CurrencyExchangeService::class)->create(['exchange_date' => $d(1), 'exchanger' => 'صرافة الميدان',
            'pay_account_id' => $cashMain, 'safe_account_id' => $safe, 'usd_amount' => 1500, 'rate' => $rate(1)], $admin);
    }

    /** المرحلة 4: عملاء، مبيعات نقطة البيع بالدفع المتعدد، جملة بالدولار، قبض، ومرتجعات حرة ومن فاتورة */
    private function seedSales(User $admin, Branch $main, Branch $second, \App\Models\Warehouse $wMain, \App\Models\Warehouse $wSecond, callable $d, callable $rate): void
    {
        $customers = app(\App\Services\Sales\CustomerService::class);
        $sales = app(\App\Services\Sales\SalesService::class);
        $acc = fn ($key) => \App\Models\Account::where('system_key', $key)->orWhere('code', $key)->first()->id;
        $item = fn ($code) => \App\Models\Item::where('code', $code)->value('id');
        $cashMain = $acc("cash_lyd.branch.{$main->id}");
        $cashSecond = $acc("cash_lyd.branch.{$second->id}");
        $c1 = User::where('username', 'cashier1')->first();
        $c2 = User::where('username', 'cashier2')->first();
        $ws = User::where('username', 'wholesale1')->first();

        $mohamed = $customers->create(['name' => 'محمد علي', 'phone' => '0917778899', 'payment_days' => 30, 'credit_limit' => 3000, 'opening_balance' => 350, 'opening_date' => $d(27)]);
        $rayan = $customers->create(['name' => 'شركة الريان للاتصالات', 'phone' => '0213334455', 'payment_days' => 45, 'address' => 'مصراتة',
            'opening_balance' => 1500, 'opening_date' => $d(95)]);
        $benghazi = $customers->create(['name' => 'Benghazi Mobile Center', 'phone' => '0612223344', 'currency_code' => 'USD', 'payment_days' => 30, 'address' => 'بنغازي']);
        $customers->create(['name' => 'سالم الورفلي', 'phone' => '0945551122']);

        $pos = function (User $u, int $days, int $wh, array $lines, array $payments, array $extra = []) use ($sales, $d) {
            return $sales->post('pos', ['invoice_date' => $d($days), 'warehouse_id' => $wh, 'lines' => $lines, 'payments' => $payments] + $extra, $u);
        };
        // مبيعات يومية في الفرعين
        foreach ([9, 7, 5, 3, 2, 1, 0] as $i => $days) {
            $pos($c1, $days, $wMain->id, [['item_id' => $item('P00011'), 'qty' => 2 + $i % 3], ['item_id' => $item('P00006'), 'qty' => 1 + $i % 2]],
                [['method' => 'cash', 'amount' => (2 + $i % 3) * 10 + (1 + $i % 2) * 20, 'account_id' => $cashMain]]);
            $pos($c2, $days, $wSecond->id, [['item_id' => $item('P00010'), 'qty' => 1], ['item_id' => $item('P00005'), 'qty' => 1]],
                [['method' => $i % 2 ? 'card' : 'cash', 'amount' => 60, 'account_id' => $cashSecond]]);
        }
        // هاتف بالدفع المتعدد: كاش + بطاقة + آجل على محمد
        $phoneSale = $pos($c1, 6, $wMain->id, [['item_id' => $item('P00001'), 'qty' => 1, 'imei' => '356789100000011'], ['item_id' => $item('P00010'), 'qty' => 1]],
            [['method' => 'cash', 'amount' => 500, 'account_id' => $cashMain], ['method' => 'card', 'amount' => 300, 'reference' => '482915'], ['method' => 'credit', 'amount' => 365]], ['customer_id' => $mohamed->id]);
        $pos($c1, 4, $wMain->id, [['item_id' => $item('P00003'), 'qty' => 1], ['item_id' => $item('P00008'), 'qty' => 1]],
            [['method' => 'transfer', 'amount' => 1135, 'reference' => 'مصرف الجمهورية']], ['customer_name' => 'زبون حوالة', 'customer_phone' => '0920001122']);
        // خصم من المدير
        $sales->post('pos', ['invoice_date' => $d(2), 'warehouse_id' => $wMain->id, 'customer_id' => $mohamed->id, 'discount' => 50,
            'lines' => [['item_id' => $item('P00002'), 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 2250, 'account_id' => $cashMain]]], $admin);

        // جملة: دينار جزء آجل للريان (بتجاوز من المدير لأن عليه دين أكثر من 90 يوماً)، ودولار آجل لبنغازي
        $sales->post('wholesale', ['invoice_date' => $d(8), 'warehouse_id' => $wMain->id, 'customer_id' => $rayan->id,
            'lines' => [['item_id' => $item('P00005'), 'qty' => 10, 'unit_price' => 35], ['item_id' => $item('P00006'), 'qty' => 20, 'unit_price' => 14]],
            'payments' => [['method' => 'cash', 'amount' => 230, 'account_id' => $cashMain], ['method' => 'credit', 'amount' => 400]]], $admin);
        $sales->post('wholesale', ['invoice_date' => $d(5), 'warehouse_id' => $wMain->id, 'customer_id' => $benghazi->id, 'currency_code' => 'USD', 'fx_rate' => $rate(5),
            'lines' => [['item_id' => $item('P00008'), 'qty' => 5, 'unit_price' => 9.5], ['item_id' => $item('P00015'), 'qty' => 4, 'unit_price' => 12]],
            'payments' => [['method' => 'credit', 'amount' => 95.5]]], $ws);

        // قبض
        $receipts = app(\App\Services\Sales\CustomerReceiptService::class);
        $receipts->receive(['receipt_date' => $d(3), 'customer_id' => $mohamed->id, 'account_id' => $cashMain, 'amount' => 300, 'notes' => 'دفعة'], $c1);
        $receipts->receive(['receipt_date' => $d(1), 'customer_id' => $benghazi->id, 'account_id' => $acc('usd_safe'), 'amount' => 50, 'fx_rate' => $rate(1)], $admin);

        // مرتجع من فاتورة (الكفر) ومرتجع حر نقدي بدون فاتورة
        $returns = app(\App\Services\Sales\SalesReturnService::class);
        $returns->post(['sales_invoice_id' => $phoneSale->id, 'return_date' => $d(5), 'refund_type' => 'credit', 'notes' => 'لون غير مناسب',
            'lines' => [['invoice_line_id' => $phoneSale->lines->firstWhere('item_id', $item('P00010'))->id, 'qty' => 1]]], $admin);
        $returns->post(['return_date' => $d(1), 'warehouse_id' => $wSecond->id, 'refund_type' => 'cash', 'refund_account_id' => $cashSecond, 'customer_name' => 'زبون بدون فاتورة',
            'notes' => 'شاحن لا يعمل', 'lines' => [['item_id' => $item('P00005'), 'qty' => 1, 'unit_price' => 45]]], $admin);

        // مردود مشتريات حر على مؤسسة النور
        app(\App\Services\Purchasing\PurchaseReturnService::class)->post(['return_date' => $d(2), 'warehouse_id' => $wMain->id,
            'supplier_id' => \App\Models\Supplier::where('name', 'مؤسسة النور للإكسسوارات')->value('id'), 'refund_type' => 'supplier', 'notes' => 'كابلات تالفة',
            'lines' => [['item_id' => $item('P00006'), 'qty' => 5, 'unit_price' => 7.5]]], $admin);
    }

    /** المرحلة 5: الموظفون والفنيون، قاعدة عمولة، خدمات صيانة وبرمجة، وإقفال وردية */
    private function seedStaff(User $admin, Branch $main, Branch $second, \App\Models\Warehouse $wMain): void
    {
        $emp = app(\App\Services\Staff\EmployeeService::class);
        $user = fn ($u) => User::where('username', $u)->value('id');
        $emp->create(['name' => 'علي الكاشير', 'phone' => '0911230001', 'job_title' => 'كاشير', 'branch_id' => $main->id, 'user_id' => $user('cashier1'), 'base_salary' => 1500, 'hired_at' => now()->subYear()->toDateString()]);
        $emp->create(['name' => 'خالد الكاشير', 'phone' => '0921230002', 'job_title' => 'كاشير', 'branch_id' => $second->id, 'user_id' => $user('cashier2'), 'base_salary' => 1400]);
        $emp->create(['name' => 'مراد بائع الجملة', 'phone' => '0911230003', 'job_title' => 'بائع جملة', 'branch_id' => $main->id, 'user_id' => $user('wholesale1'), 'base_salary' => 1800]);
        $tech = $emp->create(['name' => 'أسامة الفني', 'phone' => '0911230004', 'job_title' => 'فني صيانة', 'branch_id' => $main->id, 'user_id' => $user('tech1'),
            'base_salary' => 1000, 'is_technician' => true, 'technician_rate' => 40]);
        $soft = $emp->create(['name' => 'يوسف فني البرمجة', 'phone' => '0911230005', 'job_title' => 'فني برمجة وتركيب', 'branch_id' => $main->id,
            'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 30]);

        $cat = fn ($n) => \App\Models\ItemCategory::where('name', $n)->value('id');
        \App\Models\CommissionRule::create(['name' => 'عمولة الإكسسوارات والحمايات', 'category_ids' => [$cat('كفرات وحمايات'), $cat('شواحن وكوابل'), $cat('إكسسوارات')],
            'daily_target' => 100, 'rate' => 5, 'basis' => 'all']);

        // إقفال وردية الفرع الثاني بعجز 5 دينار على الكاشير
        $shifts = app(\App\Services\Staff\ShiftService::class);
        $c2 = User::find($user('cashier2'));
        if ($open = \App\Models\Shift::openFor($c2)) {
            // الكاشير يسلّم ورديته، والمحاسب (المدير هنا) يعدّ النقد ويقفلها فيُرحَّل الإيراد إلى خزينة الإيرادات
            $shifts->submit($open, ['notes' => 'نهاية الدوام'], $c2);
            $expected = $shifts->expectedCash($open);
            $shifts->close($open, ['counted_cash' => \App\Support\Money::fromMinor($expected - 5000), 'notes' => 'عجز بسيط'], $admin);
        }

        // خدمات اليوم: تركيب شاشة مع القطعة، تبديل منفذ شحن، تفليش
        $sales = app(\App\Services\Sales\SalesService::class);
        $cash = \App\Models\Account::where('system_key', "cash_lyd.branch.{$main->id}")->value('id');
        $item = fn ($code) => \App\Models\Item::where('code', $code)->value('id');
        $t1 = User::find($user('tech1'));
        $today = now()->toDateString();
        $sales->post('pos', ['invoice_date' => $today, 'warehouse_id' => $wMain->id, 'customer_name' => 'زبون صيانة', 'customer_phone' => '0917001100',
            'lines' => [['item_id' => $item('P00012'), 'qty' => 1]], 'services' => [['type' => 'installation', 'description' => 'تركيب شاشة A15', 'amount' => 80, 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => 300, 'account_id' => $cash]]], $t1);
        $sales->post('pos', ['invoice_date' => $today, 'warehouse_id' => $wMain->id,
            'services' => [['type' => 'maintenance', 'description' => 'تنظيف وإصلاح منفذ الشحن', 'amount' => 50, 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => 50, 'account_id' => $cash]]], $t1);
        $sales->post('pos', ['invoice_date' => $today, 'warehouse_id' => $wMain->id,
            'services' => [['type' => 'software', 'description' => 'تفليش وتحديث نظام', 'amount' => 40, 'employee_id' => $tech->id, 'pay_share' => false]],
            'payments' => [['method' => 'card', 'amount' => 40, 'reference' => '771203']]], User::find($user('cashier1')));
    }

    /** المرحلة 6: مصروفات بسندات صرف، قبض، تحويل للمصرف، سلفة، كشف مرتبات، وإعادة تقييم الدولار */
    private function seedFinance(User $admin, Branch $main, Branch $second, callable $d): void
    {
        $v = app(\App\Services\Finance\VoucherService::class);
        $acc = fn ($key) => \App\Models\Account::where('system_key', $key)->orWhere('code', $key)->first()->id;
        $cashMain = $acc("cash_lyd.branch.{$main->id}");
        $cashSecond = $acc("cash_lyd.branch.{$second->id}");
        $pay = fn ($days, $money, $counter, $amount, $party, $notes) => $v->post(['type' => 'payment', 'voucher_date' => $d($days), 'money_account_id' => $money,
            'counter_account_id' => $acc($counter), 'amount' => $amount, 'party' => $party, 'notes' => $notes], $admin);
        $pay(25, $acc('110301'), 'exp_rent', 3500, 'صاحب العقار', 'إيجار الفرع الرئيسي');
        $pay(24, $cashSecond, 'exp_rent', 1800, 'صاحب العقار', 'إيجار الفرع الثاني');
        $pay(12, $cashMain, 'exp_utilities', 320, 'الشركة العامة للكهرباء', 'فاتورة كهرباء');
        $pay(10, $cashMain, 'exp_telecom', 150, 'ليبيانا', 'إنترنت المحل');
        $pay(6, $cashSecond, 'exp_misc', 45, null, 'أدوات تنظيف وضيافة');
        $pay(3, $acc('110301'), 'exp_card_fees', 28.5, 'المصرف', 'عمولة نقاط البيع');
        $v->post(['type' => 'transfer', 'voucher_date' => $d(4), 'money_account_id' => $cashMain, 'counter_account_id' => $acc('110301'), 'amount' => 5000, 'notes' => 'إيداع نقدية بالمصرف'], $admin);
        $v->post(['type' => 'receipt', 'voucher_date' => $d(2), 'money_account_id' => $cashMain, 'counter_account_id' => $acc('owner_current'), 'amount' => 1000, 'party' => 'المالك', 'notes' => 'دفعة من جاري المالك'], $admin);
        $ali = \App\Models\Employee::where('name', 'علي الكاشير')->first();
        $v->post(['type' => 'advance', 'voucher_date' => $d(8), 'money_account_id' => $cashMain, 'employee_id' => $ali->id, 'amount' => 300, 'notes' => 'سلفة'], $admin);

        // مسودة كشف مرتبات الشهر الحالي لتجربتها
        app(\App\Services\Finance\PayrollService::class)->draft(now()->format('Y-m'), ['advance_pct' => 50], $admin);

        // المرحلة 7: طابعات، باركود إضافي، أصول ثابتة وإهلاك، تسوية بطاقات، سعر دولار الهواتف
        \App\Models\Printer::create(['name' => 'طابعة الكاشير — الرئيسي', 'type' => 'receipt80', 'documents' => ['receipt'], 'branch_id' => $main->id, 'is_active' => true, 'notes' => 'حرارية USB']);
        \App\Models\Printer::create(['name' => 'طابعة الملصقات', 'type' => 'label', 'label_width' => 40, 'label_height' => 25, 'documents' => ['labels'], 'is_active' => true]);
        $charger = \App\Models\Item::where('barcode', '6970000000005')->first();
        $charger?->barcodes()->create(['barcode' => '6970000000105']);
        $rateNow = \App\Models\ExchangeRate::rateFor('USD', now()->toDateString());
        \App\Models\Item::whereIn('category_id', \App\Models\ItemCategory::where('name', 'هواتف ذكية')->pluck('id'))->whereNull('price_rate')->update(['price_rate' => $rateNow]);
        $fa = app(\App\Services\Finance\FixedAssetService::class);
        $cat = fn ($n) => \App\Models\AssetCategory::where('name', $n)->value('id');
        $fa->register(['name' => 'واجهات عرض زجاجية', 'asset_category_id' => $cat('الأثاث والديكورات'), 'branch_id' => $main->id, 'acquired_at' => $d(20), 'cost' => 6000,
            'funding' => 'cash', 'money_account_id' => $cashMain], $admin);
        $fa->register(['name' => 'جهاز كمبيوتر الكاشير', 'asset_category_id' => $cat('أجهزة الحاسوب والبرمجيات'), 'branch_id' => $main->id, 'acquired_at' => now()->subYear()->startOfYear()->toDateString(),
            'cost' => 2400, 'funding' => 'opening', 'entry_date' => $d(28), 'opening_accumulated' => 600], $admin);
        $fa->run($d(1), $admin);
        $cs = app(\App\Services\Finance\CardSettlementService::class);
        $open = $cs->preview($d(1))['open'];
        if ((float) $open > 0) {
            $cs->post(['settle_date' => $d(1), 'gross' => $open, 'notes' => 'مطابق لكشف الجهاز'], $admin);
        }

        // إعادة تقييم الدولار اليوم بسعر أعلى قليلاً
        $rate = (float) \App\Models\ExchangeRate::rateFor('USD', now()->toDateString()) + 0.05;
        app(\App\Services\Finance\ClosingService::class)->revalue(now()->toDateString(), $rate, $admin);
    }

    /** المرحلة 8: طلبات توصيل (معلّقة / مسلّمة / محصّلة / مرتجعة)، أجهزة صيانة بحالات مختلفة، ووردية مسلَّمة بانتظار إقفال المحاسب */
    private function seedPhase8(User $admin, Branch $main, \App\Models\Warehouse $wMain): void
    {
        $u = fn ($n) => User::where('username', $n)->first();
        $c1 = $u('cashier1');
        $item = fn ($code) => \App\Models\Item::where('code', $code)->value('id');
        $today = now()->toDateString();
        $delivery = app(\App\Services\Sales\DeliveryService::class);
        $sales = app(\App\Services\Sales\SalesService::class);
        $co = $delivery->saveCompany(['name' => 'شركة التوصيل السريع', 'phone' => '0913334444', 'default_fee' => 15]);
        $delivery->saveCompany(['name' => 'مندوب الحي', 'phone' => '0925556666', 'default_fee' => 10]);
        $sell = fn ($code, $name, $addr) => $sales->post('pos', ['invoice_date' => $today, 'warehouse_id' => $wMain->id,
            'lines' => [['item_id' => $item($code), 'qty' => 1]],
            'payments' => [['method' => 'delivery', 'amount' => 'AUTO']],
            'delivery' => ['company_id' => $co->id, 'recipient_name' => $name, 'recipient_phone' => '0917'.random_int(100000, 999999), 'address' => $addr]], $c1);
        $o1 = $sell('P00004', 'سالم الورفلي', 'طرابلس — حي الأندلس')->delivery;
        $o2 = $sell('P00005', 'هدى المصراتي', 'طرابلس — السراج')->delivery;
        $o3 = $sell('P00006', 'عبدالله الزاوي', 'جنزور')->delivery;
        $sell('P00004', 'مريم بن علي', 'تاجوراء');
        $delivery->markDelivered($o1, $c1);
        $delivery->markDelivered($o2, $c1);
        $safe = \App\Models\Account::where('system_key', "revenue_safe.branch.{$main->id}")->value('id');
        $delivery->settle($co, ['settle_date' => $today, 'account_id' => $safe, 'orders' => [$o1->id => ['selected' => 1]], 'notes' => 'تحصيل تجريبي'], $admin);
        $delivery->returnOrder($o3, ['notes' => 'الزبون رفض الاستلام'], $admin);

        // الصيانة
        $m = app(\App\Services\Sales\MaintenanceService::class);
        $tech = \App\Models\Employee::where('is_technician', true)->value('id');
        $j1 = $m->receive(['customer_name' => 'أحمد الطرابلسي', 'customer_phone' => '0911112222', 'device' => 'Samsung A15', 'imei' => '356789012345678',
            'problem' => 'الشاشة مكسورة', 'accessories' => 'بدون', 'estimate' => 250, 'technician_id' => $tech, 'promised_date' => now()->addDays(2)->toDateString()], $c1);
        $m->update($j1, ['status' => 'in_progress', 'diagnosis' => 'تحتاج شاشة أصلية', 'note' => 'بدأ العمل'], $u('tech1'));
        $j2 = $m->receive(['customer_name' => 'نادية الفيتوري', 'customer_phone' => '0923334444', 'device' => 'iPhone 11', 'problem' => 'لا يشحن', 'technician_id' => $tech], $c1);
        $m->update($j2, ['status' => 'ready', 'diagnosis' => 'تنظيف منفذ الشحن', 'estimate' => 40], $u('tech1'));
        $j3 = $m->receive(['customer_name' => 'فرج الككلي', 'customer_phone' => '0915556666', 'device' => 'Redmi Note 12', 'problem' => 'تفليش ونسيان رمز القفل', 'technician_id' => $tech], $c1);
        $m->update($j3, ['status' => 'ready', 'diagnosis' => 'تم التفليش'], $u('tech1'));
        $m->deliver($j3->fresh(), ['amount' => 60, 'payment_method' => 'cash'], $c1);
        $m->receive(['customer_name' => 'زبون جديد', 'customer_phone' => '0917778888', 'device' => 'Oppo A57', 'problem' => 'سماعة المكالمات ضعيفة'], $c1);

        // الكاشير الأول يسلّم ورديته؛ تبقى بانتظار إقفال المحاسب
        if ($open = \App\Models\Shift::openFor($c1)) {
            app(\App\Services\Staff\ShiftService::class)->submit($open, ['declared_cash' => \App\Support\Money::fromMinor(app(\App\Services\Staff\ShiftService::class)->expectedCash($open)), 'notes' => 'تسليم نهاية الدوام'], $c1);
        }
    }
}
