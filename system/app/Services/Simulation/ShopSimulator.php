<?php

namespace App\Services\Simulation;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DeliveryCompany;
use App\Models\DeliveryOrder;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\MaintenanceJob;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\IntegrityChecker;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Accounting\OpeningEntryImportService;
use App\Services\Finance\CardSettlementService;
use App\Services\Finance\CashBoxService;
use App\Services\Finance\ClosingService;
use App\Services\Finance\FixedAssetService;
use App\Services\Finance\PayrollService;
use App\Services\Finance\StatementService;
use App\Services\Finance\VoucherService;
use App\Services\Inventory\ItemLedgerService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Purchasing\CurrencyExchangeService;
use App\Services\Purchasing\PurchaseReturnService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\CustomerReceiptService;
use App\Services\Sales\CustomerService;
use App\Services\Sales\DeliveryService;
use App\Services\Sales\MaintenanceService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use App\Services\Staff\EmployeeService;
use App\Services\Staff\ShiftService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * محاكاة سنة مالية كاملة لمحل هواتف بفرعين — بيانات وهمية بحجم كبير.
 * كل عملية تمر عبر خدمات المنظومة نفسها (نفس مسار الشاشات)، ثم إقفال السنة وفحص السلامة.
 */
class ShopSimulator
{
    /** @var callable|null */
    public $log = null;

    private int $year;

    private float $scale;

    private int $every;

    private int $newYearDays;

    /** @var array<string, array{n:int, ms:float, err:int, msgs:array<string,int>}> */
    private array $stats = [];

    private array $u = [];

    private array $emp = [];

    private array $wh = [];

    private array $branch = [];

    /** @var array<int, Item> */
    private array $items = [];

    private array $qty = [];

    private array $sold = [];

    private array $done = [];

    private array $rates = [];

    private array $pendingImports = [];

    private array $retail = [];

    private array $wholesaleLyd = [];

    private ?Customer $wholesaleUsd = null;

    private array $suppliers = [];

    private array $companies = [];

    private string $today = '';

    /** عدد السنوات المحاكاة (كل سنة تُقفل ثم تبدأ التالية) */
    private int $years = 1;

    /** الوضع الكبير: 10 موظفين، آلاف الأصناف، ~100 فاتورة بيع و~10 فواتير شراء يومياً */
    private bool $big = false;

    private int $itemCount = 3000;

    /** @var array<string, list<int>> أصناف كل قسم (لاختيار سريع مع آلاف الأصناف) */
    private array $byCat = [];

    private ?string $priceRate = null;

    /** @var array<string, Account> عهدة كل موظف مشتريات */
    private array $custody = [];

    public function __construct(private int $seed = 2025) {}

    public function run(int $year, float $scale = 1.0, int $every = 1, int $newYearDays = 10, int $years = 1, bool $big = false, int $itemCount = 3000): array
    {
        mt_srand($this->seed);
        $this->year = $year;
        $this->years = max(1, $years);
        $this->big = $big;
        $this->itemCount = max(100, $itemCount);
        $this->scale = max(0.05, $scale);
        $this->every = max(1, $every);
        $this->newYearDays = $newYearDays;
        $started = microtime(true);
        try {
            $this->setup();
            for ($y = $year; $y < $year + $this->years; $y++) {
                $day = Carbon::create($y, 1, 1);
                $end = Carbon::create($y, 12, 31);
                $i = 0;
                while ($day->lte($end)) {
                    if ($i % $this->every === 0 || $day->isLastOfMonth()) {
                        $this->simulateDay($day->copy());
                    }
                    if ($day->isLastOfMonth()) {
                        $this->say(sprintf('  %s: %s فاتورة بيع، %s فاتورة شراء حتى الآن (%.0f ث)', $day->format('Y-m'), number_format($this->count('بيع نقطة البيع') + $this->count('بيع جملة')),
                            number_format($this->count('شراء محلي')), microtime(true) - $started));
                    }
                    $day->addDay();
                    $i++;
                }
                $this->closeYear($y);
            }
            for ($k = 0; $k < $this->newYearDays; $k++) {
                $this->simulateDay(Carbon::create($year + $this->years, 1, 1)->addDays($k));
            }
        } finally {
            Carbon::setTestNow();
        }
        $total = microtime(true) - $started;

        return ['seconds' => $total, 'stats' => $this->stats, 'reports' => $this->measureReports(), 'counts' => $this->counts()];
    }

    // ───────────────────────────── الإعداد ─────────────────────────────

    private function setup(): void
    {
        $y = $this->year;
        $this->at("{$y}-01-01 08:00");
        $accounts = app(AccountService::class);
        $main = Branch::updateOrCreate(['code' => 'B1'], ['name' => 'الفرع الرئيسي', 'address' => 'طرابلس — شارع عمر المختار', 'phone' => '0910000001']);
        $second = Branch::updateOrCreate(['code' => 'B2'], ['name' => 'الفرع الثاني', 'address' => 'طرابلس — قرجي', 'phone' => '0920000002']);
        foreach ([$main, $second] as $b) {
            $accounts->ensureBranchAccounts($b);
        }
        $this->branch = ['main' => $main, 'second' => $second];
        $this->wh = ['main' => Warehouse::ensureDefaultFor($main), 'second' => Warehouse::ensureDefaultFor($second)];

        $role = fn ($key) => Role::where('key', $key)->value('id');
        $mk = fn ($username, $name, $roleKey, $branch, $pass = '123456') => User::updateOrCreate(['username' => $username],
            ['name' => $name, 'password' => $pass, 'role_id' => $role($roleKey), 'branch_id' => $branch?->id]);
        if ($this->big) {
            // 10 موظفين: مدير (يعمل محاسباً أيضاً)، 7 مبيعات، 2 مشتريات
            $admin = $mk('admin', 'المدير', 'admin', null, 'admin123');
            $this->u = [
                'admin' => $admin, 'accountant' => $admin, 'tech1' => $admin,
                'cashier1' => $mk('cashier1', 'كاشير الرئيسي 1', 'cashier', $main),
                'cashier3' => $mk('cashier3', 'كاشير الرئيسي 2', 'cashier', $main),
                'cashier4' => $mk('cashier4', 'كاشير الرئيسي 3', 'cashier', $main),
                'cashier5' => $mk('cashier5', 'كاشير الرئيسي 4', 'cashier', $main),
                'cashier2' => $mk('cashier2', 'كاشير الفرع الثاني 1', 'cashier', $second),
                'cashier6' => $mk('cashier6', 'كاشير الفرع الثاني 2', 'cashier', $second),
                'wholesale1' => $mk('wholesale1', 'بائع الجملة', 'wholesale', $main),
                'purchaser1' => $mk('purchaser1', 'مشتريات الرئيسي', 'purchaser', $main),
                'purchaser2' => $mk('purchaser2', 'مشتريات الفرع الثاني', 'purchaser', $second),
            ];
        } else {
        $this->u = [
            'admin' => $mk('admin', 'المدير', 'admin', null, 'admin123'),
            'accountant' => $mk('accountant', 'المحاسب', 'accountant', null),
            'cashier1' => $mk('cashier1', 'كاشير الرئيسي (صباحي)', 'cashier', $main),
            'cashier3' => $mk('cashier3', 'كاشير الرئيسي (مسائي)', 'cashier', $main),
            'cashier2' => $mk('cashier2', 'كاشير الفرع الثاني', 'cashier', $second),
            'wholesale1' => $mk('wholesale1', 'بائع الجملة', 'wholesale', $main),
            'tech1' => $mk('tech1', 'فني الصيانة', 'technician', $main),
            'purchaser1' => $mk('purchaser1', 'مشتريات', 'purchaser', $main),
        ];
        }
        Auth::login($this->u['admin']);

        for ($fy = $y; $fy <= $y + $this->years; $fy++) {
            FiscalYear::firstOrCreate(['name' => (string) $fy], ['start_date' => "{$fy}-01-01", 'end_date' => "{$fy}-12-31", 'status' => 'open', 'valuation_method' => 'average']);
        }

        // سعر صرف يومي: مسار عشوائي بين 6.9 و 7.9
        $r = 7.20;
        $rows = [];
        $d = Carbon::create($y, 1, 1);
        $last = Carbon::create($y + $this->years, 1, 31);
        while ($d->lte($last)) {
            // الوضع الكبير: الدولار يتحرك أوسع ويرتفع ببطء عبر السنوات (لاختبار تحديث الأسعار والاحتياطي)
            $r = $this->big ? max(6.5, min(9.5, $r + (mt_rand(-100, 108) / 10000))) : max(6.9, min(7.9, $r + (mt_rand(-100, 104) / 10000)));
            $this->rates[$d->toDateString()] = number_format($r, 4, '.', '');
            $rows[] = ['currency_code' => 'USD', 'rate_date' => $d->toDateString(), 'rate' => number_format($r, 4, '.', ''), 'created_by' => $this->u['admin']->id,
                'created_at' => now(), 'updated_at' => now()];
            $d->addDay();
        }
        ExchangeRate::where('currency_code', 'USD')->whereDateBetween('rate_date', "{$y}-01-01", ($y + $this->years).'-01-31')->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            ExchangeRate::insert($chunk);
        }

        $this->op('موظفون وفنيون', function () use ($main, $second) {
            $e = app(EmployeeService::class);
            $this->emp['cashier1'] = $e->create(['name' => 'علي الكاشير', 'phone' => '0911230001', 'job_title' => 'كاشير', 'branch_id' => $main->id, 'user_id' => $this->u['cashier1']->id, 'base_salary' => 1500]);
            $this->emp['cashier3'] = $e->create(['name' => 'سارة الكاشير', 'phone' => '0911230006', 'job_title' => 'كاشير', 'branch_id' => $main->id, 'user_id' => $this->u['cashier3']->id, 'base_salary' => 1400]);
            $this->emp['cashier2'] = $e->create(['name' => 'خالد الكاشير', 'phone' => '0921230002', 'job_title' => 'كاشير', 'branch_id' => $second->id, 'user_id' => $this->u['cashier2']->id, 'base_salary' => 1400]);
            $this->emp['wholesale1'] = $e->create(['name' => 'مراد بائع الجملة', 'phone' => '0911230003', 'job_title' => 'بائع جملة', 'branch_id' => $main->id, 'user_id' => $this->u['wholesale1']->id, 'base_salary' => 1800]);
            $this->emp['tech'] = $e->create(['name' => 'أسامة الفني', 'phone' => '0911230004', 'job_title' => 'فني صيانة', 'branch_id' => $main->id, 'user_id' => $this->big ? null : $this->u['tech1']->id,
                'base_salary' => 1000, 'is_technician' => true, 'technician_rate' => 40]);
            $this->emp['soft'] = $e->create(['name' => 'يوسف فني البرمجة', 'phone' => '0911230005', 'job_title' => 'فني برمجة وتركيب', 'branch_id' => $main->id,
                'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 30]);
            $this->emp['store'] = $e->create(['name' => 'عمر أمين المخزن', 'phone' => '0911230007', 'job_title' => 'أمين مخزن', 'branch_id' => $main->id,
                'user_id' => $this->u['purchaser1']->id, 'base_salary' => 1300]);
            if ($this->big) {
                foreach ([['cashier4', 'هشام الكاشير', $main, 1400], ['cashier5', 'منى الكاشير', $main, 1400], ['cashier6', 'طارق الكاشير', $second, 1350],
                    ['purchaser2', 'نبيل المشتريات', $second, 1300]] as $n => [$key, $name, $b, $sal]) {
                    $this->emp[$key] = $e->create(['name' => $name, 'phone' => '09112310'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'job_title' => str_starts_with($key, 'cashier') ? 'كاشير' : 'مشتريات',
                        'branch_id' => $b->id, 'user_id' => $this->u[$key]->id, 'base_salary' => $sal]);
                }
            }
        });

        $this->openingEntry();
        $this->big ? $this->bigItems() : $this->items();
        if ($this->big) {
            $this->op('موردون محليون إضافيون', function () {
                foreach (['شركة الأمل للهواتف', 'مؤسسة النور للإكسسوارات', 'مركز قطع الغيار الأصلية'] as $n) {
                    $this->suppliers[$n] ??= Supplier::where('name', $n)->first();
                }
                foreach (['مخازن الشروق للإكسسوارات', 'شركة الوفاء للكفرات والحمايات', 'مؤسسة البيان للسماعات', 'مستودع الأندلس للشواحن والكوابل', 'وكالة النجم للهواتف'] as $n) {
                    $this->suppliers[$n] = app(\App\Services\Purchasing\SupplierService::class)->create(['name' => $n, 'phone' => '0913'.mt_rand(100000, 999999), 'currency_code' => 'LYD', 'payment_days' => 30]);
                }
            });
            $this->op('فتح عهد المشتريات', function () use ($main, $second) {
                $c = app(\App\Services\Finance\CustodyService::class);
                $this->custody['purchaser1'] = $c->open('نبيل وعمر — مشتريات الرئيسي', $main->id);
                $this->custody['purchaser2'] = $c->open('مشتريات الفرع الثاني', $second->id);
            });
        }
        $this->op('شركات التوصيل وقاعدة العمولة', function () {
            $d = app(DeliveryService::class);
            $this->companies[] = $d->saveCompany(['name' => 'شركة التوصيل السريع', 'phone' => '0913334444', 'default_fee' => 15]);
            $this->companies[] = $d->saveCompany(['name' => 'مندوب الحي', 'phone' => '0925556666', 'default_fee' => 10]);
            $cat = fn ($n) => ItemCategory::where('name', $n)->value('id');
            \App\Models\CommissionRule::create(['name' => 'عمولة الإكسسوارات', 'category_ids' => [$cat('شواحن'), $cat('كوابل'), $cat('حمايات شاشة'), $cat('كفرات'), $cat('سماعات')],
                'daily_target' => 150, 'rate' => 5, 'basis' => 'all']);
        });
        $this->op('عملاء التجزئة', function () {
            $c = app(CustomerService::class);
            foreach ([['سالم الورفلي', '0945551122'], ['هدى المصراتي', '0921113344'], ['فرج الككلي', '0915556666'], ['نادية الفيتوري', '0923334444'], ['أحمد الطرابلسي', '0911112222']] as [$n, $p]) {
                $this->retail[] = $c->create(['name' => $n, 'phone' => $p, 'payment_days' => 30, 'credit_limit' => 6000]);
            }
        });
        $this->op('أصول ثابتة', function () use ($main) {
            $fa = app(FixedAssetService::class);
            $cat = fn ($n) => \App\Models\AssetCategory::where('name', $n)->value('id');
            $fa->register(['name' => 'واجهات عرض زجاجية', 'asset_category_id' => $cat('الأثاث والديكورات'), 'branch_id' => $main->id, 'acquired_at' => $this->today, 'cost' => 12000,
                'funding' => 'cash', 'money_account_id' => $this->acc('110301')], $this->u['admin']);
            $fa->register(['name' => 'أجهزة كمبيوتر وطابعات', 'asset_category_id' => $cat('أجهزة الحاسوب والبرمجيات'), 'branch_id' => $main->id,
                'acquired_at' => ($this->year - 2).'-01-01', 'cost' => 6000, 'funding' => 'opening', 'entry_date' => $this->today, 'opening_accumulated' => 2400], $this->u['admin']);
        });
    }

    /** القيد الافتتاحي من ملف (نفس مسار شاشة «القيد الافتتاحي من Excel») مع إنشاء العملاء والموردين */
    private function openingEntry(): void
    {
        $this->op('القيد الافتتاحي من ملف', function () {
            $rate = $this->rate();
            $code = fn ($key) => Account::where('system_key', $key)->value('code');
            $rows = [];
            $add = function ($c, $name, $dr, $cr, $usd = '', $party = '', $phone = '', $parent = '') use (&$rows) {
                $rows[] = [$c, $name, $dr, $cr, $usd, '', $party, $phone, $parent];
            };
            $add($code('revenue_safe.branch.'.$this->branch['main']->id), '', 60000, '');
            $add($code('revenue_safe.branch.'.$this->branch['second']->id), '', 25000, '');
            $add('110301', '', 250000, '');
            $usdBase = round(30000 * (float) $rate, 3);
            $add($code('usd_safe'), '', $usdBase, '', 30000);
            $customers = [['شركة الريان للاتصالات', '0213334455', 8500], ['محل النور للهواتف', '0914440001', 4200], ['مؤسسة الصفوة', '0924440002', 6100],
                ['محلات الزاوية موبايل', '0234440003', 3300], ['مركز سبها للاتصالات', '0714440004', 5000], ['الأمانة للإلكترونيات', '0514440005', 2900]];
            $dr = 60000 + 25000 + 250000 + $usdBase;
            foreach ($customers as [$n, $p, $b]) {
                $add('', $n, $b, '', '', 'عميل', $p);
                $dr += $b;
            }
            $usdCustomer = round(4000 * (float) $rate, 3);
            $add('', 'Benghazi Mobile Center', $usdCustomer, '', 4000, 'عميل', '0612223344');
            $dr += $usdCustomer;
            $cr = 0;
            foreach ([['شركة الأمل للهواتف', '0911234567', 18000], ['مؤسسة النور للإكسسوارات', '0925556677', 4500], ['مركز قطع الغيار الأصلية', '0917776655', 2600]] as [$n, $p, $b]) {
                $add('', $n, '', $b, '', 'مورد', $p);
                $cr += $b;
            }
            foreach ([['Shenzhen Mobile Trading Co.', '+8613800000000', 6000], ['Dubai Phones LLC', '+971501234567', 2500]] as [$n, $p, $usd]) {
                $base = round($usd * (float) $rate, 3);
                $add('', $n, '', $base, $usd, 'مورد', $p);
                $cr += $base;
            }
            // حساب مصرف جديد غير موجود في الدليل: يُنشأ من الملف تحت مجموعة المصارف
            $add('', 'مصرف التجارة والتنمية — حساب جاري', 15000, '', '', '', '', $code('banks'));
            $dr += 15000;
            $add($code('capital'), '', '', round($dr - $cr, 3));
            $dir = storage_path('app/simulation');
            @mkdir($dir, 0775, true);
            $path = $dir.'/opening.csv';
            $fh = fopen($path, 'w');
            fputcsv($fh, array_values(OpeningEntryImportService::COLUMNS));
            foreach ($rows as $row) {
                fputcsv($fh, $row);
            }
            fclose($fh);
            $svc = app(OpeningEntryImportService::class);
            $parsed = $svc->parse($path, 'csv', $rate);
            if ($parsed['errors'] > 0) {
                $msgs = collect($parsed['rows'])->pluck('error')->filter()->implode(' | ');
                throw new AccountingException('أخطاء في ملف القيد الافتتاحي: '.$msgs);
            }
            $svc->import($parsed, $this->today, 'opening.csv');
        });
        $this->wholesaleLyd = Customer::where('currency_code', 'LYD')->where('notes', 'like', '%القيد الافتتاحي%')->get()->all();
        $this->wholesaleUsd = Customer::where('currency_code', 'USD')->first();
        foreach (Supplier::all() as $s) {
            $this->suppliers[$s->name] = $s;
        }
    }

    /** الأصناف (هواتف، شواحن، كوابل، حمايات، كفرات، سماعات، قطع غيار) ورصيد أول المدة في المستودعين */
    private function items(): void
    {
        $list = [
            // [القسم، الاسم، سعر البيع، الجملة، حد الطلب، قطعة غيار، IMEI، التكلفة، كمية الرئيسي، كمية الثاني]
            ['هواتف', 'سامسونج Galaxy A15 — 128GB', 1150, 1080, 4, false, true, 940, 20, 10],
            ['هواتف', 'سامسونج Galaxy A55 — 256GB', 2350, 2250, 2, false, true, 2010, 8, 4],
            ['هواتف', 'شاومي Redmi Note 13 — 128GB', 1050, 990, 4, false, true, 860, 20, 10],
            ['هواتف', 'شاومي Redmi 13C — 128GB', 690, 650, 4, false, true, 560, 20, 10],
            ['هواتف', 'تكنو Spark 20 — 128GB', 620, 585, 4, false, true, 500, 15, 8],
            ['هواتف', 'آيفون 15 — 128GB', 5200, 5050, 1, false, true, 4650, 4, 2],
            ['شواحن', 'شاحن سريع 25W Type-C', 45, 35, 15, false, false, 22.5, 120, 60],
            ['شواحن', 'شاحن سامسونج أصلي 45W', 120, 100, 5, false, false, 75, 30, 15],
            ['شواحن', 'شاحن سيارة مزدوج', 35, 27, 8, false, false, 15, 40, 20],
            ['كوابل', 'كابل Type-C إلى Type-C — 1م', 20, 14, 20, false, false, 7.75, 200, 100],
            ['كوابل', 'كابل لايتننغ أصلي', 35, 28, 10, false, false, 18, 80, 40],
            ['كوابل', 'كابل Micro USB', 12, 8, 10, false, false, 4, 80, 40],
            ['حمايات شاشة', 'حماية شاشة زجاج 9H', 10, 6, 40, false, false, 1.8, 400, 200],
            ['حمايات شاشة', 'حماية شاشة خصوصية', 25, 18, 10, false, false, 7, 100, 50],
            ['كفرات', 'كفر سيليكون A15', 15, 10, 15, false, false, 4, 150, 80],
            ['كفرات', 'كفر آيفون 15 شفاف', 35, 25, 8, false, false, 12, 60, 30],
            ['سماعات', 'سماعة بلوتوث لاسلكية', 85, 70, 6, false, false, 48, 40, 20],
            ['سماعات', 'سماعة سلكية 3.5مم', 15, 10, 10, false, false, 5.5, 100, 50],
            ['إكسسوارات', 'باور بنك 10000mAh', 95, 80, 5, false, false, 61, 30, 15],
            ['قطع غيار', 'شاشة A15 أصلية', 220, null, 3, true, false, 150, 15, 3],
            ['قطع غيار', 'شاشة Redmi Note 13', 260, null, 3, true, false, 175, 12, 3],
            ['قطع غيار', 'بطارية آيفون 11', 140, null, 3, true, false, 85, 12, 3],
            ['قطع غيار', 'منفذ شحن Type-C', 45, null, 5, true, false, 12, 40, 10],
            ['قطع غيار', 'زجاج خلفي آيفون 15', 180, null, 2, true, false, 110, 8, 2],
        ];
        $this->op('الأصناف ورصيد أول المدة', function () use ($list) {
            $cats = [];
            $open = ['main' => [], 'second' => []];
            foreach ($list as $n => [$cat, $name, $price, $whole, $min, $spare, $imei, $cost, $q1, $q2]) {
                $cats[$cat] ??= ItemCategory::firstOrCreate(['name' => $cat], ['sort' => count($cats) + 1])->id;
                $item = Item::create(['code' => 'S'.str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT), 'name' => $name, 'category_id' => $cats[$cat],
                    'barcode' => '62'.str_pad((string) ($n + 1), 11, '0', STR_PAD_LEFT), 'sale_price' => $price, 'wholesale_price' => $whole, 'min_qty' => $min,
                    'is_spare_part' => $spare, 'track_imei' => $imei, 'last_cost' => $cost]);
                $open['main'][] = ['item_id' => $item->id, 'qty' => $q1, 'unit_cost' => (string) $cost];
                $open['second'][] = ['item_id' => $item->id, 'qty' => $q2, 'unit_cost' => (string) $cost];
            }
            $docs = app(StockDocumentService::class);
            foreach (['main', 'second'] as $w) {
                $docs->postOpening(['doc_date' => $this->today, 'warehouse_id' => $this->wh[$w]->id, 'notes' => 'جرد بداية السنة', 'lines' => $open[$w]]);
            }
        });
        $this->indexItems();
    }

    private function indexItems(): void
    {
        $this->items = [];
        $this->byCat = [];
        foreach (Item::with('category')->get() as $item) {
            $this->items[$item->id] = $item;
            $this->byCat[$item->category->name][] = $item->id;
        }
    }

    /**
     * الوضع الكبير: آلاف الأصناف تُدخل كما يفعل المحل فعلاً — ملف إكسل الرصيد الافتتاحي لكل مستودع
     * (بالباركود والضمان، وIMEI لكل هاتف في الرئيسي)، عبر نفس خدمة شاشة الاستيراد.
     */
    private function bigItems(): void
    {
        $brands = [['سامسونج', ['Galaxy A05', 'Galaxy A15', 'Galaxy A25', 'Galaxy A35', 'Galaxy A55', 'Galaxy S23', 'Galaxy S24', 'Galaxy M14', 'Galaxy Z Flip5', 'Galaxy Note 20']],
            ['شاومي', ['Redmi 13C', 'Redmi 12', 'Redmi Note 12', 'Redmi Note 13', 'Redmi Note 13 Pro', 'Poco X6', 'Poco M6', 'Xiaomi 13T', 'Xiaomi 14', 'Redmi A3']],
            ['آيفون', ['11', '12', '13', '13 Pro', '14', '14 Pro', '15', '15 Plus', '15 Pro', '15 Pro Max']],
            ['تكنو', ['Spark 10', 'Spark 20', 'Spark 20 Pro', 'Camon 20', 'Camon 30', 'Pova 5', 'Pop 8', 'Spark Go', 'Phantom V', 'Pova 6']],
            ['إنفينكس', ['Hot 30', 'Hot 40', 'Hot 40 Pro', 'Note 30', 'Note 40', 'Smart 8', 'Zero 30', 'GT 20', 'Hot 40i', 'Smart 7']],
            ['أوبو', ['A17', 'A38', 'A58', 'A78', 'A98', 'Reno 10', 'Reno 11', 'A18', 'A79', 'Find X5']],
            ['ريلمي', ['C51', 'C53', 'C55', 'C67', 'Note 50', '11', '11 Pro', '12', 'GT 6', 'Narzo 60']],
            ['هونر', ['X6a', 'X7b', 'X8b', 'X9b', '90', 'Magic 6', '200', 'X5 Plus', 'Play 8', 'X8a']],
            ['فيفو', ['Y17s', 'Y27', 'Y36', 'Y100', 'V29', 'V30', 'Y03', 'Y28', 'T2', 'X100']],
            ['نوكيا', ['C12', 'C22', 'C32', 'G22', 'G42', 'X30', '105', '110', '2660 Flip', 'C21']]];
        $models = [];
        foreach ($brands as [$b, $ms]) {
            foreach ($ms as $m) {
                $models[] = "{$b} {$m}";
            }
        }
        $want = $this->itemCount;
        $quota = ['هواتف' => 0.10, 'قطع غيار' => 0.13, 'كفرات' => 0.30, 'حمايات شاشة' => 0.17, 'شواحن' => 0.07, 'كوابل' => 0.07, 'سماعات' => 0.08, 'إكسسوارات' => 0.08];
        $gen = [
            'هواتف' => function () use ($models) {
                foreach ($models as $k => $m) {
                    foreach (['64GB', '128GB', '256GB'] as $j => $gb) {
                        $cost = (str_contains($m, 'آيفون') ? 2600 : (str_contains($m, 'نوكيا') ? 120 : 420)) + ($k % 10) * (str_contains($m, 'آيفون') ? 320 : 140) + $j * 160;
                        yield ["{$m} — {$gb}", $cost, 1.16, true];
                    }
                }
            },
            'قطع غيار' => function () use ($models) {
                foreach (['شاشة', 'بطارية', 'منفذ شحن', 'زجاج خلفي', 'كاميرا خلفية', 'سماعة مكالمات'] as $j => $part) {
                    foreach ($models as $k => $m) {
                        yield ["{$part} {$m}", [140, 60, 12, 45, 90, 18][$j] * (str_contains($m, 'آيفون') ? 1.8 : 1) + $k % 7 * 5, 1.5, false];
                    }
                }
            },
            'كفرات' => function () use ($models) {
                foreach (['سيليكون', 'شفاف', 'جلد محفظة', 'مضاد للصدمات', 'مغناطيسي', 'كربون'] as $j => $t) {
                    foreach ($models as $k => $m) {
                        foreach (['أسود', 'أزرق', 'وردي'] as $c => $color) {
                            yield ["كفر {$t} {$m} {$color}", 3 + $j * 2 + $c * 0.5, 2.6, false];
                        }
                    }
                }
            },
            'حمايات شاشة' => function () use ($models) {
                foreach (['زجاج 9H', 'خصوصية', 'نانو مرن', 'زجاج كامل الحواف', 'مضاد للانعكاس', 'حماية كاميرا'] as $j => $t) {
                    foreach ($models as $m) {
                        yield ["حماية {$t} {$m}", 1.5 + $j * 1.2, 3.5, false];
                    }
                }
            },
            'شواحن' => function () {
                foreach (['سامسونج', 'أنكر', 'باسيوس', 'شاومي', 'جرين', 'يوجرين', 'أوراكس', 'لينوفو'] as $k => $b) {
                    foreach (['10W', '18W', '20W', '25W', '33W', '45W', '65W', 'سيارة مزدوج', 'لاسلكي 15W', 'شاحن ساعة', 'رأس فقط 20W', 'مع كابل Type-C', 'مع كابل لايتننغ', 'GaN 100W', 'مكتبي 4 منافذ', 'سفر متعدد', 'سيارة سريع 30W', 'مغناطيسي', 'متنقل 2 منفذ', 'أصلي', 'PD 30W', 'PD 35W', 'QC 3.0', 'سيارة 3 منافذ', 'بطيء 5W', '40W', '120W'] as $j => $t) {
                        yield ["شاحن {$b} {$t}", 9 + $j * 3 + $k, 1.9, false];
                    }
                }
            },
            'كوابل' => function () {
                foreach (['سامسونج', 'أنكر', 'باسيوس', 'شاومي', 'جرين', 'يوجرين', 'أوراكس', 'لينوفو'] as $k => $b) {
                    foreach (['Type-C إلى Type-C', 'Type-C إلى USB', 'لايتننغ', 'Micro USB', '3 في 1'] as $j => $t) {
                        foreach (['0.5م', '1م', '2م', '3م', 'مضفر 1م', 'مضفر 2م'] as $l => $len) {
                            yield ["كابل {$b} {$t} {$len}", 3 + $j * 2 + $l + $k * 0.5, 2.2, false];
                        }
                    }
                }
            },
            'سماعات' => function () {
                foreach (['سامسونج', 'أنكر', 'باسيوس', 'شاومي', 'جي بي إل', 'سوني', 'لينوفو', 'كيو سي واي'] as $k => $b) {
                    foreach (['بلوتوث لاسلكية', 'إيربودز', 'سلكية 3.5مم', 'سلكية Type-C', 'رأس كبيرة', 'رياضية', 'ألعاب', 'عازلة للضوضاء', 'مكبر صوت صغير', 'مكبر صوت كبير',
                        'سماعة سيارة', 'لاسلكية برو', 'نكباند', 'أطفال', 'سلكية لايتننغ', 'بلوتوث بطارية كبيرة', 'سماعة أذن واحدة', 'مكبر مقاوم للماء', 'ميكروفون لاسلكي', 'إيربودز برو', 'جيمنج RGB', 'كلاسيك', 'مايك مدمج', 'ستيريو', 'مينى', 'برو ماكس', 'سبورت', 'لايت', 'نيو', 'إيكو'] as $j => $t) {
                        yield ["سماعة {$b} {$t}", 6 + $j * 4 + $k * 2, 1.8, false];
                    }
                }
            },
            'إكسسوارات' => function () {
                foreach (['باور بنك 5000mAh', 'باور بنك 10000mAh', 'باور بنك 20000mAh', 'حامل سيارة', 'حامل مكتبي', 'عصا سيلفي', 'ساعة ذكية', 'سوار ذكي', 'ذاكرة 32GB', 'ذاكرة 64GB',
                    'ذاكرة 128GB', 'فلاشة 64GB', 'قلم لمس', 'حلقة إصبع', 'منظف شاشة', 'إضاءة تصوير', 'ترايبود', 'محول OTG', 'قارئ ذاكرة', 'حقيبة هاتف', 'مروحة هاتف', 'لاصق خلفي', 'شريحة نانو', 'وصلة HDMI', 'حامل دراجة'] as $j => $t) {
                    foreach (['أسود', 'أبيض', 'أزرق', 'أحمر', 'ذهبي', 'فضي', 'وردي', 'أخضر', 'رمادي', 'بنفسجي', 'كحلي'] as $c => $color) {
                        yield ["{$t} {$color}", 5 + $j * 4 + $c, 1.9, false];
                    }
                }
            },
        ];
        $rows = ['main' => [], 'second' => []];
        $n = 0;
        $imei = 351000000000000;
        foreach ($quota as $cat => $share) {
            $limit = (int) round($want * $share);
            $k = 0;
            foreach ($gen[$cat]() as [$name, $cost, $markup, $phone]) {
                if ($k++ >= $limit) {
                    break;
                }
                $n++;
                $cost = round($cost, 2);
                $price = $phone ? round($cost * $markup / 5) * 5 : max(5, round($cost * $markup / 0.5) * 0.5);
                $whole = $phone ? round($cost * 1.07 / 5) * 5 : round($price * 0.82, 1);
                $barcode = '629'.str_pad((string) $n, 10, '0', STR_PAD_LEFT);
                $war = $phone ? (str_contains($name, 'آيفون') ? 12 : 6) : ($cat === 'سماعات' || $cat === 'إكسسوارات' && str_contains($name, 'ساعة') ? 3 : '');
                [$q1, $q2] = $phone ? [mt_rand(2, 6), mt_rand(0, 3)] : ($cat === 'قطع غيار' ? [mt_rand(1, 6), mt_rand(0, 2)] : [mt_rand(5, 40), mt_rand(0, 20)]);
                $base = ['', $name, $cat, $barcode, 'قطعة'];
                if ($phone) {
                    for ($u = 0; $u < $q1; $u++) {
                        $rows['main'][] = [...$base, 1, $cost, $price, $whole, (string) ($imei++), $war];
                    }
                } else {
                    $rows['main'][] = [...$base, $q1, $cost, $price, $whole, '', $war];
                }
                if ($q2 > 0) {
                    $rows['second'][] = [...$base, $q2, $cost, $price, $whole, '', ''];
                }
            }
        }
        $svc = app(\App\Services\Inventory\StockImportService::class);
        $dir = storage_path('app/simulation');
        @mkdir($dir, 0775, true);
        foreach (['main', 'second'] as $w) {
            $this->op('استيراد الرصيد الافتتاحي من إكسل', function () use ($rows, $w, $dir, $svc) {
                $path = "{$dir}/opening-{$w}.xlsx";
                $writer = new \OpenSpout\Writer\XLSX\Writer;
                $writer->openToFile($path);
                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(array_values(\App\Services\Inventory\StockImportService::COLUMNS)));
                foreach ($rows[$w] as $r) {
                    $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues($r));
                }
                $writer->close();
                $parsed = $svc->parse($path, 'xlsx', true);
                if ($parsed['errors'] > 0) {
                    $bad = collect($parsed['rows'])->filter(fn ($r) => $r['errors'])->take(5)->map(fn ($r) => $r['row'].': '.implode('، ', $r['errors']))->implode(' | ');
                    throw new AccountingException("أخطاء في ملف {$w}: {$parsed['errors']} — {$bad}");
                }
                $svc->import($parsed, ['doc_date' => $this->today, 'warehouse_id' => $this->wh[$w]->id, 'notes' => 'رصيد أول المدة من ملف إكسل'], $this->u['admin'], false);

                return count($rows[$w]);
            }, $w === 'main' ? 'المستودع الرئيسي' : 'الفرع الثاني');
        }
        // إعدادات بعد الاستيراد: قطع الغيار، وحد إعادة الطلب حسب نوع الصنف
        DB::table('items')->whereIn('category_id', ItemCategory::where('name', 'قطع غيار')->select('id'))->update(['is_spare_part' => true, 'min_qty' => 2]);
        DB::table('items')->whereIn('category_id', ItemCategory::where('name', 'هواتف')->select('id'))->update(['min_qty' => 2]);
        DB::table('items')->where('min_qty', 0)->update(['min_qty' => 5]);
        foreach (StockBalance::selectRaw('item_id, SUM(qty) q, SUM(avg_value) v')->groupBy('item_id')->get() as $b) {
            if ($b->q > 0) {
                DB::table('items')->where('id', $b->item_id)->whereNull('last_cost')->update(['last_cost' => round($b->v / $b->q, 3)]);
            }
        }
        $this->indexItems();
        $this->say(sprintf('  الأصناف: %s صنف في %s قسماً', number_format(count($this->items)), count($this->byCat)));
    }

    // ───────────────────────────── اليوم ─────────────────────────────

    private function simulateDay(Carbon $day): void
    {
        $this->at($day->toDateString().' 09:00');
        $this->loadStock();
        $friday = $day->isFriday();
        // عند محاكاة يوم من كل N أيام يمثّل اليوم مبيعات الأيام التي يغطيها (حتى تبقى السنة واقعية)
        $f = ($friday ? 0.5 : 1.0) * ($day->year < $this->year + $this->years ? $this->every : 1);

        $this->morning();
        // نقطة البيع: كاشيران في الرئيسي وكاشير في الفرع الثاني
        // الوضع الكبير: 6 كاشيرات ~16 فاتورة لكل منهم + الجملة ≈ 100 فاتورة بيع يومياً
        $tills = $this->big ? [['cashier1', 'main', 17], ['cashier3', 'main', 17], ['cashier4', 'main', 16], ['cashier5', 'main', 15], ['cashier2', 'second', 15], ['cashier6', 'second', 14]]
            : [['cashier1', 'main', 12], ['cashier3', 'main', 10], ['cashier2', 'second', 11]];
        foreach ($tills as [$u, $w, $avg]) {
            $n = $this->poisson($avg * $this->scale * $f);
            for ($k = 0; $k < $n; $k++) {
                $this->at($day->toDateString().sprintf(' %02d:%02d', 10 + intdiv($k * 10, max(1, $n)), mt_rand(0, 59)));
                $this->posSale($this->u[$u], $w);
            }
        }
        // الجملة
        $n = $this->poisson(($this->big ? 4 : 3) * $this->scale * $f);
        for ($k = 0; $k < $n; $k++) {
            $this->wholesaleSale();
        }
        // الصيانة: استلام أجهزة جديدة
        $n = $this->poisson(2 * $this->scale * $f);
        for ($k = 0; $k < $n; $k++) {
            $this->receiveJob();
        }
        $this->at($day->toDateString().' 18:00');
        $this->returns();
        $this->backOffice($day);
        $this->at($day->toDateString().' 21:30');
        $this->closeShifts();
        $this->afterClose($day);
    }

    /** صباحاً: التوصيل، تقدّم أعمال الصيانة وتسليمها، ومرتجعات الأمس */
    private function morning(): void
    {
        foreach (DeliveryOrder::where('status', 'pending')->whereDate('created_at', '<', $this->today)->with('invoice')->get() as $o) {
            if (mt_rand(1, 100) <= 90) {
                $this->op('تسليم طلبية توصيل', fn () => app(DeliveryService::class)->markDelivered($o, $this->u['cashier1']));
            } else {
                $this->op('إرجاع طلبية توصيل', fn () => app(DeliveryService::class)->returnOrder($o, ['notes' => 'الزبون لم يستلم'], $this->u['accountant']));
            }
        }
        $m = app(MaintenanceService::class);
        foreach (MaintenanceJob::whereIn('status', ['received', 'in_progress', 'waiting_parts', 'ready'])->get() as $job) {
            $age = Carbon::parse($job->created_at)->diffInDays(Carbon::parse($this->today));
            if ($job->status === 'received' && $age >= 1) {
                $this->op('صيانة: بدء العمل', fn () => $m->update($job, ['status' => 'in_progress', 'diagnosis' => 'تم الفحص', 'note' => 'بدأ العمل'], $this->u['tech1']));
            } elseif ($job->status === 'in_progress' && $age >= 2) {
                if (mt_rand(1, 100) <= 5) {
                    $this->op('صيانة: إرجاع دون إصلاح', fn () => $m->close($job, 'returned', 'لا تتوفر القطعة', $this->u['cashier1']));
                } else {
                    $this->op('صيانة: جاهز', fn () => $m->update($job, ['status' => 'ready', 'diagnosis' => 'تم الإصلاح'], $this->u['tech1']));
                }
            } elseif ($job->status === 'ready') {
                $this->deliverJob($job);
            }
        }
    }

    /** مرتجعات: نسبة صغيرة من فواتير الأمس، يسجّلها المحاسب بعد الظهر على وردية الكاشير المفتوحة (يُرد من خزينته) */
    private function returns(): void
    {
        $yesterday = Carbon::parse($this->today)->subDay()->toDateString();
        $invoices = SalesInvoice::with('lines', 'payments')->where('kind', 'pos')->whereDate('invoice_date', $yesterday)->whereHas('lines')->get();
        foreach ($invoices as $inv) {
            if (mt_rand(1, 1000) > 15 || $inv->payments->contains('method', 'delivery')) {
                continue;
            }
            $this->salesReturn($inv);
        }
    }

    private function posSale(User $user, string $w): void
    {
        $wh = $this->wh[$w];
        $roll = mt_rand(1, 100);
        $lines = [];
        $services = [];
        if ($roll <= 55) {
            foreach ($this->pick($w, ['شواحن', 'كوابل', 'حمايات شاشة', 'كفرات', 'سماعات', 'إكسسوارات'], mt_rand(1, 3)) as $id) {
                $lines[$id] = ['item_id' => $id, 'qty' => min($this->qty[$wh->id][$id], mt_rand(1, 100) <= 80 ? 1 : 2)];
            }
        } elseif ($roll <= 72) {
            foreach ($this->pick($w, ['هواتف'], 1) as $id) {
                $lines[$id] = ['item_id' => $id, 'qty' => 1] + ($this->big ? ['imei' => '35'.mt_rand(1000000, 9999999).mt_rand(100000, 999999)] : []);
            }
            foreach ($this->pick($w, ['حمايات شاشة', 'كفرات'], mt_rand(0, 2)) as $id) {
                $lines[$id] = ['item_id' => $id, 'qty' => 1];
            }
        } elseif ($roll <= 84) {
            $services[] = ['type' => 'software', 'description' => ['تفليش وتحديث نظام', 'تخطي حساب جوجل', 'نقل بيانات', 'تثبيت برامج'][mt_rand(0, 3)], 'amount' => mt_rand(2, 8) * 10, 'employee_id' => $this->emp['tech']->id];
        } elseif ($roll <= 93) {
            foreach ($this->pick($w, ['قطع غيار'], 1) as $id) {
                $lines[$id] = ['item_id' => $id, 'qty' => 1];
                $services[] = ['type' => 'installation', 'description' => 'تركيب '.$this->items[$id]->name, 'amount' => mt_rand(3, 10) * 10, 'employee_id' => $this->emp['tech']->id];
            }
        } else {
            $services[] = ['type' => 'maintenance', 'description' => ['تنظيف منفذ الشحن', 'إصلاح زر التشغيل', 'فك وتنظيف', 'لحام سماعة'][mt_rand(0, 3)], 'amount' => mt_rand(3, 8) * 10, 'employee_id' => $this->emp['tech']->id];
        }
        if (! $lines && ! $services) {
            return;
        }
        $lines = array_values($lines);
        $data = ['invoice_date' => $this->today, 'warehouse_id' => $wh->id, 'lines' => $lines, 'services' => $services];
        $total = 0;
        foreach ($lines as $l) {
            $total += Money::toMinor($this->items[$l['item_id']]->sale_price) * $l['qty'];
        }
        foreach ($services as $s) {
            $total += Money::toMinor($s['amount']);
        }
        $p = mt_rand(1, 100);
        $type = 'بيع نقطة البيع';
        if ($p <= 66) {
            $data['payments'] = [['method' => 'cash', 'amount' => 'AUTO']];
        } elseif ($p <= 78) {
            $data['payments'] = [['method' => 'card', 'amount' => 'AUTO', 'reference' => (string) mt_rand(100000, 999999)]];
        } elseif ($p <= 83) {
            $data['payments'] = [['method' => 'transfer', 'amount' => 'AUTO', 'reference' => 'مصرف الجمهورية']];
            $data['customer_name'] = 'زبون حوالة';
            $data['customer_phone'] = '0920'.mt_rand(100000, 999999);
        } elseif ($p <= 89 && ! $services) {
            $data['currency_code'] = 'USD';
            $data['fx_rate'] = $this->rate();
            $data['payments'] = [['method' => 'cash', 'amount' => 'AUTO']];
            $type = 'بيع نقطة البيع بالدولار';
        } elseif ($p <= 92 && ! $services) {
            $data['payments'] = [['method' => 'delivery', 'amount' => 'AUTO']];
            $data['delivery'] = ['company_id' => $this->companies[mt_rand(0, 1)]->id, 'recipient_name' => 'زبون توصيل', 'recipient_phone' => '0917'.mt_rand(100000, 999999),
                'address' => ['طرابلس — حي الأندلس', 'جنزور', 'تاجوراء', 'عين زارة'][mt_rand(0, 3)]];
            $type = 'بيع توصيل';
        } elseif ($p <= 95) {
            $data['customer_id'] = $this->retail[mt_rand(0, count($this->retail) - 1)]->id;
            $data['payments'] = [['method' => 'credit', 'amount' => 'AUTO']];
            $type = 'بيع آجل لعميل';
        } elseif ($p <= 97 && $user->can('sales.usd')) {
            // دفع مختلط: نصف الفاتورة تقريباً بدولارات صحيحة والباقي بالدينار
            $dollars = max(1, intdiv((int) ($total / 2 / (float) $this->rate()), 1000));
            $usdBase = Money::toMinor(Money::multiply((string) $dollars, $this->rate()));
            if ($usdBase >= $total) {
                $data['payments'] = [['method' => 'usd', 'amount' => $dollars]];
            } else {
                $data['payments'] = [['method' => 'usd', 'amount' => $dollars], ['method' => 'cash', 'amount' => Money::fromMinor($total - $usdBase)]];
            }
            $type = 'دفع مختلط دولار ودينار';
        } else {
            $cash = intdiv($total, 2000) * 1000;
            $data['payments'] = [['method' => 'cash', 'amount' => Money::fromMinor($cash)], ['method' => 'card', 'amount' => Money::fromMinor($total - $cash), 'reference' => (string) mt_rand(100000, 999999)]];
            $type = 'بيع بدفع مقسّم';
        }
        $inv = $this->op('بيع نقطة البيع', fn () => app(SalesService::class)->post('pos', $data, $user), $type);
        if ($inv) {
            $this->consume($wh->id, $lines);
        }
    }

    private function wholesaleSale(): void
    {
        $w = 'main';
        $wh = $this->wh[$w];
        $lines = [];
        foreach ($this->pick($w, ['شواحن', 'كوابل', 'حمايات شاشة', 'كفرات', 'سماعات', 'هواتف'], mt_rand(2, 4)) as $id) {
            $isPhone = $this->items[$id]->category->name === 'هواتف';
            $q = min((int) floor($this->qty[$wh->id][$id] / 3), $isPhone ? mt_rand(1, 3) : mt_rand(5, 20));
            if ($q > 0) {
                $lines[] = ['item_id' => $id, 'qty' => $q];
            }
        }
        if (! $lines) {
            return;
        }
        $usd = mt_rand(1, 100) <= 15;
        $data = ['invoice_date' => $this->today, 'warehouse_id' => $wh->id, 'lines' => $lines];
        if ($usd) {
            $data += ['customer_id' => $this->wholesaleUsd->id, 'currency_code' => 'USD', 'fx_rate' => $this->rate(), 'payments' => [['method' => 'credit', 'amount' => 'AUTO']]];
        } else {
            $c = $this->wholesaleLyd[mt_rand(0, count($this->wholesaleLyd) - 1)];
            $data += ['customer_id' => $c->id, 'payments' => [['method' => mt_rand(1, 100) <= 70 ? 'credit' : 'cash', 'amount' => 'AUTO']]];
        }
        $inv = $this->op('بيع جملة', fn () => app(SalesService::class)->post('wholesale', $data, $this->u['wholesale1']), $usd ? 'بيع جملة بالدولار' : 'بيع جملة بالدينار');
        if ($inv) {
            $this->consume($wh->id, $lines);
        }
    }

    private function receiveJob(): void
    {
        $devices = ['Samsung A15', 'iPhone 11', 'Redmi Note 13', 'Redmi 13C', 'iPhone 15', 'Tecno Spark 20', 'Samsung A55', 'Oppo A57'];
        $problems = ['الشاشة مكسورة', 'لا يشحن', 'البطارية تفرغ بسرعة', 'تفليش ونسيان رمز القفل', 'الزجاج الخلفي مكسور', 'سماعة المكالمات ضعيفة'];
        $this->op('صيانة: استلام جهاز', fn () => app(MaintenanceService::class)->receive(['customer_name' => 'زبون صيانة '.mt_rand(100, 999), 'customer_phone' => '091'.mt_rand(1000000, 9999999),
            'device' => $devices[mt_rand(0, 7)], 'problem' => $problems[mt_rand(0, 5)], 'estimate' => mt_rand(5, 25) * 10,
            'technician_id' => $this->emp['tech']->id, 'promised_date' => Carbon::parse($this->today)->addDays(3)->toDateString()], $this->u['cashier1']));
    }

    private function deliverJob(MaintenanceJob $job): void
    {
        $parts = [];
        if (mt_rand(1, 100) <= 60 && ($id = $this->pick('main', ['قطع غيار'], 1)[0] ?? null)) {
            $parts[] = ['item_id' => $id, 'qty' => 1];
        }
        $data = ['amount' => mt_rand(3, 12) * 10, 'payment_method' => mt_rand(1, 100) <= 85 ? 'cash' : 'card', 'parts' => $parts];
        if ($this->op('صيانة: تسليم وفوترة', fn () => app(MaintenanceService::class)->deliver($job, $data, $this->u['cashier1']))) {
            $this->consume($this->wh['main']->id, $parts);
        }
    }

    private function salesReturn(SalesInvoice $inv): void
    {
        $line = $inv->lines->first();
        $shift = Shift::where('user_id', $inv->seller_id)->where('status', 'open')->first();
        $data = ['sales_invoice_id' => $inv->id, 'return_date' => $this->today, 'notes' => 'الزبون أرجع الصنف',
            'lines' => [['invoice_line_id' => $line->id, 'qty' => 1]]];
        if ($inv->customer_id) {
            $data['refund_type'] = 'credit';
        } elseif ($shift) {
            $data += ['refund_type' => 'cash', 'shift_id' => $shift->id];
        } else {
            $data += ['refund_type' => 'cash', 'refund_account_id' => $inv->currency_code === 'USD' ? $this->acc('usd_safe') : $this->acc('revenue_safe.branch.'.$inv->branch_id)];
        }
        if ($this->op('مرتجع مبيعات', fn () => app(SalesReturnService::class)->post($data, $this->u['accountant']), $inv->currency_code === 'USD' ? 'مرتجع بالدولار' : 'مرتجع بالدينار')) {
            $this->qty[$inv->warehouse_id][$line->item_id] = ($this->qty[$inv->warehouse_id][$line->item_id] ?? 0) + 1;
        }
    }

    // ───────────────────────────── الإدارة والحسابات ─────────────────────────────

    private function backOffice(Carbon $day): void
    {
        $admin = $this->u['admin'];
        $acct = $this->u['accountant'];
        $m = $day->format('Y-m');
        $week = $day->format('o-W');
        $bank = $this->acc('110301');

        // استلام الاستيراد الذي وصل
        foreach ($this->pendingImports as $k => [$inv, $due]) {
            if ($this->today >= $due) {
                unset($this->pendingImports[$k]);
                $this->op('استيراد: استلام في المخزن', fn () => app(PurchaseService::class)->receive($inv->fresh(), ['received_date' => $this->today, 'warehouse_id' => $this->wh['main']->id], $admin));
            }
        }
        // أسبوعياً: إعادة الطلب، تحويل للفرع الثاني، قبض من العملاء، تسوية البطاقات، إيداع الإيرادات، مصروفات نثرية
        // إعادة الطلب: أسبوعياً، وفي الوضع الكبير يومياً (~10 فواتير شراء في اليوم)
        if ($this->once($this->big ? "reorder.{$this->today}" : "reorder.{$week}")) {
            $this->replenish();
        }
        if ($this->big) {
            $this->bigBackOffice($day, $week, $m);
        }
        if ($this->once("receipts.{$week}")) {
            foreach ([...$this->wholesaleLyd, ...$this->retail] as $c) {
                $bal = Money::toMinor(app(CustomerService::class)->balance($c)['amount']);
                if ($bal > 50000) {
                    $amt = Money::fromMinor(intdiv($bal * mt_rand(50, 90), 100000) * 1000);
                    $this->op('قبض من عميل', fn () => app(CustomerReceiptService::class)->receive(['receipt_date' => $this->today, 'customer_id' => $c->id, 'account_id' => $bank, 'amount' => $amt, 'notes' => 'دفعة أسبوعية'], $acct), 'قبض بالدينار');
                }
            }
            $bal = Money::toMinor(app(CustomerService::class)->balance($this->wholesaleUsd)['amount']);
            if ($bal > 100000) {
                $this->op('قبض من عميل', fn () => app(CustomerReceiptService::class)->receive(['receipt_date' => $this->today, 'customer_id' => $this->wholesaleUsd->id, 'account_id' => $this->acc('usd_safe'),
                    'amount' => Money::fromMinor(intdiv($bal * 7, 10000) * 1000), 'fx_rate' => $this->rate()], $acct), 'قبض بالدولار');
            }
        }
        if ($this->once("cards.{$week}")) {
            $open = app(CardSettlementService::class)->preview($this->today)['open'];
            if ((float) $open > 0) {
                $this->op('تسوية البطاقات', fn () => app(CardSettlementService::class)->post(['settle_date' => $this->today, 'gross' => $open, 'notes' => 'كشف الجهاز الأسبوعي'], $acct));
            }
            $proc = Account::bySystemKey('card_processor');
            $pb = $proc ? app(TreasuryService::class)->balance($proc)['base'] : 0;
            if ($pb > 0) {
                $this->op('تحويل من مزود البطاقات للمصرف', fn () => app(VoucherService::class)->post(['type' => 'transfer', 'voucher_date' => $this->today, 'money_account_id' => $proc->id,
                    'counter_account_id' => $bank, 'amount' => Money::fromMinor($pb), 'notes' => 'إيداع مزود البطاقات'], $acct));
            }
            $tc = Account::bySystemKey('transfer_clearing');
            $tb = app(TreasuryService::class)->balance($tc)['base'];
            if ($tb > 0) {
                $this->op('مطابقة الحوالات مع المصرف', fn () => app(JournalService::class)->post(['entry_date' => $this->today, 'description' => 'حوالات الزبائن الواردة في كشف المصرف',
                    'lines' => [['account_id' => $bank, 'debit' => Money::fromMinor($tb)], ['account_id' => $tc->id, 'credit' => Money::fromMinor($tb)]]]));
            }
        }
        if ($this->once("misc.{$week}")) {
            foreach ($this->branch as $b) {
                $this->op('سند صرف مصروفات', fn () => app(VoucherService::class)->post(['type' => 'payment', 'voucher_date' => $this->today, 'money_account_id' => $this->acc('revenue_safe.branch.'.$b->id),
                    'counter_account_id' => $this->acc('exp_misc'), 'amount' => mt_rand(40, 160), 'notes' => 'نظافة وضيافة'], $acct));
            }
        }
        // شهرياً
        if ($day->day >= 1 && $this->once("rent.{$m}")) {
            $this->op('سند صرف مصروفات', fn () => app(VoucherService::class)->post(['type' => 'payment', 'voucher_date' => $this->today, 'money_account_id' => $bank,
                'counter_account_id' => $this->acc('exp_rent'), 'amount' => 3500, 'party' => 'صاحب العقار', 'notes' => 'إيجار الفرع الرئيسي'], $acct));
            $this->op('سند صرف مصروفات', fn () => app(VoucherService::class)->post(['type' => 'payment', 'voucher_date' => $this->today, 'money_account_id' => $this->acc('revenue_safe.branch.'.$this->branch['second']->id),
                'counter_account_id' => $this->acc('exp_rent'), 'amount' => 2000, 'party' => 'صاحب العقار', 'notes' => 'إيجار الفرع الثاني'], $acct));
        }
        if ($day->day >= 5 && $this->once("import.{$m}")) {
            $this->monthlyImport();
            $this->buyUsd();
        }
        if ($day->day >= 10 && $this->once("utilities.{$m}")) {
            foreach ([['exp_utilities', 'الشركة العامة للكهرباء', mt_rand(250, 600)], ['exp_telecom', 'ليبيانا', 150]] as [$exp, $party, $amt]) {
                $this->op('سند صرف مصروفات', fn () => app(VoucherService::class)->post(['type' => 'payment', 'voucher_date' => $this->today, 'money_account_id' => $bank,
                    'counter_account_id' => $this->acc($exp), 'amount' => $amt, 'party' => $party, 'notes' => 'فاتورة شهرية'], $acct));
            }
        }
        if ($day->day >= 15 && $this->once("advance.{$m}")) {
            $e = $this->emp[['cashier1', 'cashier2', 'cashier3', 'tech'][mt_rand(0, 3)]];
            $this->op('سلفة موظف', fn () => app(VoucherService::class)->post(['type' => 'advance', 'voucher_date' => $this->today, 'money_account_id' => $this->acc('revenue_safe.branch.'.$this->branch['main']->id),
                'employee_id' => $e->id, 'amount' => mt_rand(2, 5) * 100, 'notes' => 'سلفة'], $acct));
            $this->purchaseReturn();
        }
        if ($day->day >= 25 && $this->once("pay.{$m}")) {
            $this->paySuppliers();
        }
        if ($day->month === 6 && $day->day >= 15 && $this->once('laptop')) {
            $this->op('شراء أصل ثابت', fn () => app(FixedAssetService::class)->register(['name' => 'لابتوب المحاسب', 'asset_category_id' => \App\Models\AssetCategory::where('name', 'أجهزة الحاسوب والبرمجيات')->value('id'),
                'branch_id' => $this->branch['main']->id, 'acquired_at' => $this->today, 'cost' => 3200, 'funding' => 'cash', 'money_account_id' => $bank], $admin));
        }
    }

    /** بعد إقفال الورديات: إيداع الخزينة في المصرف، والمرتبات والإهلاك والجرد آخر الشهر */
    private function afterClose(Carbon $day): void
    {
        $acct = $this->u['accountant'];
        $bank = $this->acc('110301');
        if ($day->isSaturday() || $day->isLastOfMonth()) {
            foreach ($this->branch as $b) {
                $safe = Account::where('system_key', 'revenue_safe.branch.'.$b->id)->first();
                $bal = app(TreasuryService::class)->balance($safe)['base'];
                $keep = 5000000;
                if ($bal > $keep + 1000000) {
                    $this->op('إيداع الإيرادات في المصرف', fn () => app(VoucherService::class)->post(['type' => 'transfer', 'voucher_date' => $this->today, 'money_account_id' => $safe->id,
                        'counter_account_id' => $bank, 'amount' => Money::fromMinor(intdiv($bal - $keep, 1000) * 1000), 'notes' => 'إيداع الإيرادات'], $acct));
                }
            }
        }
        if (! $day->isLastOfMonth()) {
            return;
        }
        $this->op('إهلاك الأصول الشهري', fn () => app(FixedAssetService::class)->run($this->today, $acct));
        $this->payroll($day);
        if (in_array($day->month, [3, 6, 9, 12], true)) {
            $this->stocktake();
        }
        if ($day->month === 12 && $day->year < $this->year + $this->years) {
            if ($this->big) {
                $this->bigYearEnd();
            }
            $this->op('إعادة تقييم الدولار', fn () => app(ClosingService::class)->revalue($this->today, $this->rate(), $this->u['admin']));
        }
    }

    private function payroll(Carbon $day): void
    {
        $acct = $this->u['accountant'];
        $payroll = $this->op('كشف المرتبات: إعداد', fn () => app(PayrollService::class)->draft($day->format('Y-m'), ['advance_pct' => 100, 'shortage_pct' => 100], $acct));
        if (! $payroll) {
            return;
        }
        $payroll = $this->op('كشف المرتبات: ترحيل', fn () => app(PayrollService::class)->post($payroll, $acct));
        if (! $payroll) {
            return;
        }
        foreach ($payroll->lines()->with('employee')->get() as $l) {
            if (Money::toMinor($l->net) > 0) {
                $this->op('صرف مرتب', fn () => app(VoucherService::class)->post(['type' => 'salary', 'voucher_date' => $this->today, 'money_account_id' => $this->acc('110301'),
                    'employee_id' => $l->employee_id, 'amount' => $l->net, 'notes' => 'مرتب '.$payroll->month], $acct));
            }
        }
    }

    private function stocktake(): void
    {
        $this->loadStock();
        foreach ($this->wh as $w => $wh) {
            $lines = [];
            foreach ($this->pick($w, ['كوابل', 'حمايات شاشة', 'كفرات', 'سماعات'], 4) as $id) {
                $q = $this->qty[$wh->id][$id];
                $lines[] = ['item_id' => $id, 'counted_qty' => max(0, $q + mt_rand(-2, 1))];
            }
            if ($lines) {
                $this->op('جرد ربع سنوي (تسوية)', fn () => app(StockDocumentService::class)->postAdjustment(['doc_date' => $this->today, 'warehouse_id' => $wh->id, 'notes' => 'جرد ربع سنوي', 'lines' => $lines]));
            }
        }
    }

    /** إعادة الطلب الأسبوعية حسب سرعة البيع: شراء محلي للرئيسي، وتحويل أو شراء للفرع الثاني */
    private function replenish(): void
    {
        $this->loadStock();
        $byCat = ['هواتف' => 'شركة الأمل للهواتف', 'قطع غيار' => 'مركز قطع الغيار الأصلية'];
        $bigSup = ['هواتف' => ['شركة الأمل للهواتف', 'وكالة النجم للهواتف'], 'قطع غيار' => ['مركز قطع الغيار الأصلية'], 'كفرات' => ['شركة الوفاء للكفرات والحمايات', 'مخازن الشروق للإكسسوارات'],
            'حمايات شاشة' => ['شركة الوفاء للكفرات والحمايات'], 'شواحن' => ['مستودع الأندلس للشواحن والكوابل', 'مؤسسة النور للإكسسوارات'], 'كوابل' => ['مستودع الأندلس للشواحن والكوابل'],
            'سماعات' => ['مؤسسة البيان للسماعات'], 'إكسسوارات' => ['مخازن الشروق للإكسسوارات', 'مؤسسة النور للإكسسوارات']];
        $buy = [];
        $transfer = [];
        foreach ($this->items as $id => $item) {
            foreach (['second', 'main'] as $w) {
                $whId = $this->wh[$w]->id;
                $sold = $this->sold[$whId][$id] ?? 0;
                $isPhone = $item->category->name === 'هواتف';
                $target = max((int) $item->min_qty * 3, (int) ceil($sold * ($isPhone ? 1.3 : 2.2)));
                $have = ($this->qty[$whId][$id] ?? 0) + ($w === 'main' ? $this->incoming($id) : 0);
                if ($have >= max((int) $item->min_qty, (int) ceil($target * 0.6))) {
                    continue;
                }
                $need = $target - $have;
                if ($w === 'second') {
                    $mainId = $this->wh['main']->id;
                    $spare = ($this->qty[$mainId][$id] ?? 0) - (int) $item->min_qty * 2;
                    $t = min($need, max(0, $spare));
                    if ($t > 0) {
                        $transfer[] = ['item_id' => $id, 'qty' => $t];
                        $this->qty[$mainId][$id] -= $t;
                        $need -= $t;
                    }
                }
                if ($need > 0) {
                    $supName = $this->big ? $bigSup[$item->category->name][$id % count($bigSup[$item->category->name])] : ($byCat[$item->category->name] ?? 'مؤسسة النور للإكسسوارات');
                    $buy[$w][$supName][] = ['item_id' => $id, 'qty' => $need,
                        'unit_price' => number_format((float) $item->last_cost * (1 + mt_rand(-3, 4) / 100), 2, '.', '')];
                }
            }
        }
        if ($transfer) {
            $this->op('تحويل مخزني بين الفرعين', fn () => app(StockDocumentService::class)->postTransfer(['doc_date' => $this->today, 'warehouse_id' => $this->wh['main']->id,
                'to_warehouse_id' => $this->wh['second']->id, 'notes' => 'تعزيز رصيد الفرع الثاني', 'lines' => $transfer]));
        }
        foreach ($buy as $w => $bySupplier) {
            foreach ($bySupplier as $name => $lines) {
                if ($this->big) {
                    foreach (array_chunk($lines, 40) as $chunk) {
                        $this->bigPurchase($w, $name, $chunk);
                    }

                    continue;
                }
                $cash = $name === 'مؤسسة النور للإكسسوارات' && mt_rand(1, 100) <= 25;
                $data = ['invoice_date' => $this->today, 'warehouse_id' => $this->wh[$w]->id, 'lines' => $lines, 'supplier_ref' => 'R-'.mt_rand(1000, 9999)]
                    + ($cash ? ['payment_type' => 'cash', 'pay_account_id' => $this->acc('revenue_safe.branch.'.$this->wh[$w]->branch_id), 'notes' => 'شراء نقدي']
                        : ['payment_type' => 'credit', 'supplier_id' => $this->suppliers[$name]->id]);
                if (mt_rand(1, 100) <= 30) {
                    $data['costs'] = [['description' => 'نقل', 'amount' => mt_rand(20, 80), 'pay_account_id' => $this->acc('revenue_safe.branch.'.$this->wh[$w]->branch_id)]];
                }
                $this->op('شراء محلي', fn () => app(PurchaseService::class)->postLocal($data, $this->u['admin']), $cash ? 'شراء محلي نقدي' : 'شراء محلي آجل');
            }
        }
        $this->sold = [];
    }

    private function incoming(int $itemId): int
    {
        $n = 0;
        foreach ($this->pendingImports as [$inv]) {
            $n += (int) $inv->lines->where('item_id', $itemId)->sum('qty');
        }

        return $n;
    }

    /** استيراد شهري للهواتف بالدولار: فاتورة → شحن من خزنة الدولار → جمرك وتخليص → استلام بعد أسبوع */
    private function monthlyImport(): void
    {
        $admin = $this->u['admin'];
        $rate = (float) $this->rate();
        $lines = [];
        foreach ($this->items as $id => $item) {
            if ($item->category->name !== 'هواتف') {
                continue;
            }
            $lines[] = ['item_id' => $id, 'qty' => max(2, (int) round(mt_rand(6, 14) * $this->scale * ($item->sale_price > 3000 ? 0.3 : 1))),
                'unit_price' => number_format((float) $item->last_cost / $rate * 0.92, 2, '.', '')];
        }
        $sup = mt_rand(1, 100) <= 70 ? $this->suppliers['Shenzhen Mobile Trading Co.'] : $this->suppliers['Dubai Phones LLC'];
        $inv = $this->op('استيراد: فاتورة مورد خارجي', fn () => app(PurchaseService::class)->createImport(['invoice_date' => $this->today, 'supplier_id' => $sup->id, 'fx_rate' => $this->rate(),
            'warehouse_id' => $this->wh['main']->id, 'supplier_ref' => 'IMP-'.mt_rand(10000, 99999), 'lines' => $lines], $admin));
        if (! $inv) {
            return;
        }
        $this->op('استيراد: تكلفة شحن بالدولار', fn () => app(PurchaseService::class)->addCost($inv, ['cost_date' => $this->today, 'description' => 'شحن جوي', 'currency_code' => 'USD',
            'amount' => mt_rand(150, 400), 'pay_account_id' => $this->acc('usd_safe')], $admin));
        foreach ([['جمرك', mt_rand(400, 900)], ['تخليص', mt_rand(100, 250)]] as [$desc, $amt]) {
            $this->op('استيراد: جمرك وتخليص', fn () => app(PurchaseService::class)->addCost($inv->fresh(), ['cost_date' => $this->today, 'description' => $desc, 'amount' => $amt,
                'pay_account_id' => $this->acc('110301')], $admin));
        }
        $this->pendingImports[] = [$inv->fresh('lines'), Carbon::parse($this->today)->addDays(7)->toDateString()];
    }

    /** شراء دولار من الصرافة لتغطية الموردين بالدولار (الدينار يُدفع اليوم ويُستلم الدولار في نفس اليوم) */
    private function buyUsd(): void
    {
        $t = app(TreasuryService::class);
        $need = 0;
        foreach (Supplier::where('currency_code', 'USD')->get() as $s) {
            $need += max(0, $t->balance($s->account)['fx']);
        }
        $have = $t->balance(Account::bySystemKey('usd_safe'))['fx'];
        $buy = intdiv(max(0, $need - $have) + 2000000, 1000000) * 1000;
        $bankBal = $t->balance(Account::where('code', '110301')->first())['base'];
        $buy = min($buy, (int) (intdiv((int) ($bankBal * 0.6 / (float) $this->rate()), 1000000) * 1000));
        if ($buy <= 0) {
            return;
        }
        $ex = $this->op('شراء دولار من الصرافة', fn () => app(CurrencyExchangeService::class)->create(['exchange_date' => $this->today, 'exchanger' => 'صرافة الميدان',
            'pay_account_id' => $this->acc('110301'), 'safe_account_id' => $this->acc('usd_safe'), 'usd_amount' => $buy, 'rate' => number_format((float) $this->rate() + 0.02, 4, '.', '')], $this->u['admin']));
        if ($ex) {
            $this->op('استلام الدولار من الصرافة', fn () => app(CurrencyExchangeService::class)->receive($ex, ['received_date' => $this->today], $this->u['admin']));
        }
    }

    private function paySuppliers(): void
    {
        $t = app(TreasuryService::class);
        $bank = Account::where('code', '110301')->first();
        $safe = Account::bySystemKey('usd_safe');
        foreach (Supplier::all() as $s) {
            $usd = $s->currency_code === 'USD';
            $bal = $t->balance($s->account)[$usd ? 'fx' : 'base'];
            $avail = $t->balance($usd ? $safe : $bank)[$usd ? 'fx' : 'base'] - ($usd ? 0 : 20000000);
            $amt = min((int) ($bal * 0.85), $avail);
            $amt = intdiv($amt, 1000) * 1000;
            if ($amt <= 100000) {
                continue;
            }
            $this->op('سداد مورد', fn () => app(SupplierPaymentService::class)->pay(['payment_date' => $this->today, 'supplier_id' => $s->id, 'pay_account_id' => $usd ? $safe->id : $bank->id,
                'amount' => Money::fromMinor($amt), 'notes' => 'سداد شهري'], $this->u['admin']), $usd ? 'سداد مورد بالدولار' : 'سداد مورد بالدينار');
        }
    }

    private function purchaseReturn(): void
    {
        $this->loadStock();
        $id = $this->pick('main', ['كوابل', 'شواحن'], 1)[0] ?? null;
        if (! $id || $this->qty[$this->wh['main']->id][$id] < 10) {
            return;
        }
        $q = mt_rand(2, 5);
        if ($this->op('مردود مشتريات', fn () => app(PurchaseReturnService::class)->post(['return_date' => $this->today, 'warehouse_id' => $this->wh['main']->id,
            'supplier_id' => $this->suppliers['مؤسسة النور للإكسسوارات']->id, 'refund_type' => 'supplier', 'notes' => 'تالف من المصدر',
            'lines' => [['item_id' => $id, 'qty' => $q, 'unit_price' => number_format((float) $this->items[$id]->last_cost, 2, '.', '')]]], $this->u['admin']))) {
            $this->qty[$this->wh['main']->id][$id] -= $q;
        }
    }

    private function forgottenInvoice(Shift $shift): void
    {
        $w = (int) $shift->branch_id === (int) $this->branch['main']->id ? 'main' : 'second';
        $wh = $this->wh[$w];
        $lines = [];
        foreach ($this->pick($w, ['شواحن', 'كوابل', 'كفرات', 'سماعات'], 1) as $id) {
            $lines[] = ['item_id' => $id, 'qty' => 1];
        }
        if (! $lines) {
            return;
        }
        $inv = $this->op('فاتورة منسية على الوردية', fn () => app(SalesService::class)->post('pos', ['invoice_date' => $this->today, 'warehouse_id' => $wh->id,
            'lines' => $lines, 'shift_id' => $shift->id, 'payments' => [['method' => 'cash', 'amount' => 'AUTO']]], $this->u['accountant']));
        if ($inv) {
            $this->consume($wh->id, $lines);
            if ($inv->shift_id !== $shift->id || $inv->seller_id !== $shift->user_id || $inv->payments[0]->account_id !== $shift->cash_account_id) {
                $this->stats['فاتورة منسية على الوردية']['err']++;
                $this->stats['فاتورة منسية على الوردية']['msgs'][] = 'لم تُنسب للوردية أو خزينة الكاشير';
            }
        }
    }

    /** نهاية اليوم: كل كاشير يسلّم ورديته، والمحاسب يعدّ النقد ويقفلها (عجز أو زيادة أحياناً) */
    private function closeShifts(): void
    {
        $s = app(ShiftService::class);
        foreach (Shift::where('status', 'open')->with('user')->get() as $shift) {
            $exp = $s->expectedCash($shift);
            $data = ['declared_cash' => Money::fromMinor($exp), 'notes' => 'تسليم نهاية الدوام'];
            if ($shift->usd_account_id) {
                $data['declared_usd'] = Money::fromMinor($s->expectedUsd($shift));
            }
            $this->op('وردية: تسليم الكاشير', fn () => $s->submit($shift, $data, $shift->user));
            // أحياناً نسي الكاشير تنزيل فاتورة: المحاسب يضيفها على ورديته قبل الإقفال فيُطابق النقد
            if (mt_rand(1, 100) <= 3 && Shift::find($shift->id)->status === 'submitted') {
                $this->forgottenInvoice($shift);
            }
        }
        foreach (Shift::where('status', 'submitted')->get() as $shift) {
            $exp = $s->expectedCash($shift);
            $r = mt_rand(1, 100);
            $counted = $exp + ($r <= 4 ? -mt_rand(1, 20) * 1000 : ($r <= 6 ? mt_rand(1, 10) * 1000 : 0));
            $data = ['counted_cash' => Money::fromMinor(max(0, $counted)), 'notes' => $counted < $exp ? 'عجز' : ($counted > $exp ? 'زيادة' : 'مطابق')];
            if ($counted < $exp && mt_rand(1, 100) <= 20) {
                $data['shortage_to'] = 'expense';
            }
            if (mt_rand(1, 100) <= 15 && $counted >= 200000) {
                $data['float_left'] = 100;
            }
            if ($shift->usd_account_id) {
                $eu = $s->expectedUsd($shift);
                $data['counted_usd'] = Money::fromMinor(max(0, $eu - (mt_rand(1, 100) <= 3 ? 5000 : 0)));
            }
            $this->op('وردية: إقفال المحاسب', fn () => $s->close($shift, $data, $this->u['accountant']), $counted !== $exp ? 'إقفال بعجز أو زيادة' : 'إقفال مطابق');
        }
        // تحصيل شركات التوصيل
        if (Carbon::parse($this->today)->isThursday() || Carbon::parse($this->today)->isLastOfMonth()) {
            foreach (DeliveryCompany::all() as $co) {
                $orders = DeliveryOrder::where('delivery_company_id', $co->id)->where('status', 'delivered')->pluck('id');
                if ($orders->isNotEmpty()) {
                    $this->op('تحصيل شركة التوصيل', fn () => app(DeliveryService::class)->settle($co, ['settle_date' => $this->today, 'account_id' => $this->acc('revenue_safe.branch.'.$this->branch['main']->id),
                        'orders' => $orders->mapWithKeys(fn ($id) => [$id => ['selected' => 1]])->all(), 'notes' => 'تحصيل أسبوعي'], $this->u['accountant']));
                }
            }
        }
    }

    // ───────────────────────────── إقفال السنة ─────────────────────────────

    private function closeYear(int $y): void
    {
        $this->at(($y + 1).'-01-01 08:00');
        $year = FiscalYear::where('name', (string) $y)->first();
        $this->say('  إقفال السنة المالية '.$y.' ...');
        $this->op('إقفال السنة المالية', fn () => app(ClosingService::class)->closeYear($year, $this->u['admin']));
        // توزيع الأرباح على الشريكين بقيد يومية من حساب الأرباح والخسائر (60% / 40%)
        $this->op('توزيع الأرباح على الشركاء', function () use ($y) {
            $accounts = app(AccountService::class);
            $parent = Account::bySystemKey('partners_current');
            $p1 = Account::where('parent_id', $parent->id)->where('name', 'جاري الشريك أحمد')->first() ?? $accounts->create(['parent_id' => $parent->id, 'name' => 'جاري الشريك أحمد']);
            $p2 = Account::where('parent_id', $parent->id)->where('name', 'جاري الشريك محمود')->first() ?? $accounts->create(['parent_id' => $parent->id, 'name' => 'جاري الشريك محمود']);
            $pl = Account::bySystemKey('current_year_pl');
            $rows = \App\Models\JournalLine::where('account_id', $pl->id)->selectRaw('branch_id, SUM(credit) - SUM(debit) net')->groupBy('branch_id')->get();
            $lines = [];
            $total = 0;
            foreach ($rows as $r) {
                $net = Money::toMinor($r->net);
                if ($net !== 0) {
                    $lines[] = ['account_id' => $pl->id, 'branch_id' => $r->branch_id, ($net > 0 ? 'debit' : 'credit') => Money::fromMinor(abs($net))];
                    $total += $net;
                }
            }
            if ($total === 0) {
                return null;
            }
            // الربح يُضاف لجاري الشريكين (دائن)، والخسارة تُحمَّل عليهما (مدين)
            $side = $total > 0 ? 'credit' : 'debit';
            $a = (int) round(abs($total) * 0.6);
            $lines[] = ['account_id' => $p1->id, $side => Money::fromMinor($a)];
            $lines[] = ['account_id' => $p2->id, $side => Money::fromMinor(abs($total) - $a)];

            return app(JournalService::class)->post(['entry_date' => ($y + 1).'-01-01', 'description' => ($total > 0 ? 'توزيع صافي ربح ' : 'تحميل صافي خسارة ')."{$y} على الشركاء", 'branch_id' => $this->branch['main']->id, 'lines' => $lines], ['manual' => true]);
        });
    }

    // ───────────────────────────── الوضع الكبير ─────────────────────────────

    /** فاتورة شراء يُدخلها موظف المشتريات: آجل، أو من عهدته، أو نقداً/نصف نقد ونصف تحويل (يُدخلها المدير) */
    private function bigPurchase(string $w, string $name, array $lines): void
    {
        $sup = $this->suppliers[$name] ?? null;
        if (! $sup) {
            return;
        }
        $wh = $this->wh[$w];
        $buyer = $this->u[$w === 'main' ? 'purchaser1' : 'purchaser2'];
        $total = 0;
        foreach ($lines as $l) {
            $total += Money::toMinor(Money::multiply((string) $l['qty'], $l['unit_price']));
        }
        $data = ['invoice_date' => $this->today, 'warehouse_id' => $wh->id, 'lines' => $lines, 'supplier_ref' => 'S-'.mt_rand(10000, 99999)];
        $safe = $this->acc('revenue_safe.branch.'.$wh->branch_id);
        $r = mt_rand(1, 100);
        $user = $buyer;
        $custody = $this->custody[$w === 'main' ? 'purchaser1' : 'purchaser2'] ?? null;
        if ($r <= 25 && $custody && app(\App\Services\Finance\CustodyService::class)->balance($custody) >= $total) {
            $data += ['payment_type' => 'cash', 'payments' => [['method' => 'custody', 'account_id' => $custody->id]]];
            $detail = 'شراء من العهدة';
        } elseif ($r <= 38 && app(TreasuryService::class)->balance(Account::find($safe))['base'] >= $total) {
            $data += ['payment_type' => 'cash', 'pay_account_id' => $safe];
            $user = $this->u['admin'];
            $detail = 'شراء نقدي من الخزينة';
        } elseif ($r <= 48 && $total >= 2000) {
            $half = intdiv($total, 2000) * 1000;
            $data += ['payment_type' => 'cash', 'payments' => [['method' => 'cash', 'account_id' => $safe, 'amount' => Money::fromMinor($half)],
                ['method' => 'transfer', 'account_id' => $this->acc('110301'), 'amount' => Money::fromMinor($total - $half), 'reference' => 'تحويل '.mt_rand(1000, 9999)]]];
            $user = $this->u['admin'];
            $detail = 'نصف نقد ونصف تحويل';
        } else {
            $data += ['payment_type' => 'credit', 'supplier_id' => $sup->id];
            $detail = 'شراء آجل';
        }
        if ($user === $this->u['admin'] && mt_rand(1, 100) <= 30) {
            $data['costs'] = [['description' => 'نقل', 'amount' => mt_rand(20, 80), 'pay_account_id' => $safe]];
        }
        $this->op('شراء محلي', fn () => app(PurchaseService::class)->postLocal($data, $user), $detail);
    }

    /** العهد، مرتجعات الضمان، تحديث الأسعار بسعر الدولار */
    private function bigBackOffice(Carbon $day, string $week, string $m): void
    {
        $c = app(\App\Services\Finance\CustodyService::class);
        if ($this->once("custody.{$week}")) {
            foreach ($this->custody as $acc) {
                $bal = $c->balance($acc);
                if ($bal < 15000000) {
                    $this->op('عهدة: صرف', fn () => $c->move('issue', $acc, ['date' => $this->today, 'amount' => Money::fromMinor(30000000 - $bal), 'account_id' => $this->acc('110301'), 'notes' => 'تعزيز العهدة الأسبوعي'], $this->u['admin']));
                }
            }
        }
        if ($day->day >= 20 && $this->once("custody-exp.{$m}")) {
            foreach ($this->custody as $acc) {
                $this->op('عهدة: مصروف', fn () => $c->move('expense', $acc, ['date' => $this->today, 'amount' => mt_rand(40, 150), 'account_id' => $this->acc('exp_misc'), 'notes' => 'نقل بضاعة'], $this->u['admin']));
            }
        }
        if ($this->once("warranty.{$week}")) {
            $this->warrantyReturns();
        }
        if ($day->day >= 2 && $this->once("prices.{$m}")) {
            $rate = $this->rate();
            $this->priceRate ??= $this->rates[$this->year.'-01-01'];
            if (abs((float) $rate / (float) $this->priceRate - 1) >= 0.02) {
                $phones = ItemCategory::where('name', 'هواتف')->value('id');
                $this->op('تحديث الأسعار بالدولار (ثبات مبلغ الربح + احتياطي)', function () use ($phones, $rate) {
                    $svc = app(\App\Services\Inventory\PriceUpdateService::class);
                    $ids = $svc->preview([$phones], false, $rate, $this->priceRate, 5, 'amount')->pluck('item.id')->all();
                    $r = $svc->apply($ids, [$phones], false, $rate, $this->priceRate, 5, true, $this->u['admin'], 'amount');
                    $this->priceRate = $rate;
                    foreach (Item::whereIn('id', $ids)->get() as $it) {
                        $this->items[$it->id]->sale_price = $it->sale_price;
                    }

                    return $r;
                }, (float) $rate > (float) $this->priceRate ? 'ارتفاع الدولار' : 'نزول الدولار');
            }
        }
    }

    /** زبائن يرجعون هواتف تحت الضمان: البحث بالـ IMEI في قائمة الضمانات ثم مرتجع من الفاتورة */
    private function warrantyReturns(): void
    {
        $list = \App\Models\Warranty::where('status', 'active')->whereNotNull('imei')->where('end_date', '>=', $this->today)
            ->where('start_date', '<=', Carbon::parse($this->today)->subDays(10)->toDateString())->inRandomOrder()->limit(mt_rand(1, 4))->get();
        foreach ($list as $w) {
            $inv = SalesInvoice::with('lines')->find($w->sales_invoice_id);
            $line = $inv?->lines->firstWhere('id', $w->sales_invoice_line_id);
            if (! $line || $inv->payments()->where('method', 'delivery')->exists()) {
                continue;
            }
            $found = \App\Models\Warranty::where('imei', $w->imei)->where('status', 'active')->exists();
            $data = ['sales_invoice_id' => $inv->id, 'return_date' => $this->today, 'notes' => 'مرتجع ضمان — عطل مصنعي',
                'lines' => [['invoice_line_id' => $line->id, 'qty' => 1, 'imei' => $w->imei, 'defective' => true]]];
            $data += $inv->customer_id ? ['refund_type' => 'credit']
                : ['refund_type' => 'cash', 'refund_account_id' => $inv->currency_code === 'USD' ? $this->acc('usd_safe') : $this->acc('revenue_safe.branch.'.$inv->branch_id)];
            $ret = $found ? $this->op('مرتجع ضمان', fn () => app(SalesReturnService::class)->post($data, $this->u['admin']), $inv->currency_code === 'USD' ? 'بالدولار' : 'بالدينار') : null;
            if ($ret) {
                // الجهاز المعطوب ينتظر قرار المحاسب: إرجاع للمورد، أو إتلاف، أو صالح للبيع بعد الفحص
                $l = $ret->lines->first();
                $svc = app(\App\Services\Sales\DefectiveService::class);
                $r = mt_rand(1, 100);
                $sup = $r <= 55 && ! $svc->sourcePurchase($l) ? \App\Models\Supplier::where('currency_code', 'LYD')->inRandomOrder()->value('id') : null;
                if ($r <= 55) {
                    $this->op('قرار جهاز معطوب', fn () => $svc->toSupplier($l, $this->u['admin'], array_filter(['supplier_id' => $sup])), $sup ? 'إرجاع لمورد مختار' : 'إرجاع للمورد على فاتورته');
                } elseif ($r <= 85) {
                    $this->op('قرار جهاز معطوب', fn () => $svc->damage($l, $this->u['admin'], 'عطل مصنعي'), 'إتلاف');
                } else {
                    $this->op('قرار جهاز معطوب', fn () => $svc->restock($l, $this->u['admin'], 'سليم بعد الفحص'), 'صالح للبيع');
                    $this->qty[$inv->warehouse_id][$line->item_id] = ($this->qty[$inv->warehouse_id][$line->item_id] ?? 0) + 1;
                }
            }
        }
    }

    /** نهاية السنة: إتلاف التالف، وجرد شامل بعجز وفائض، ورد باقي العهد */
    private function bigYearEnd(): void
    {
        $this->loadStock();
        $docs = app(StockDocumentService::class);
        foreach ($this->wh as $w => $wh) {
            $lines = [];
            foreach ($this->pick($w, ['كفرات', 'حمايات شاشة', 'شواحن', 'كوابل', 'سماعات', 'إكسسوارات', 'قطع غيار'], 12) as $id) {
                $lines[] = ['item_id' => $id, 'qty' => min($this->qty[$wh->id][$id], mt_rand(1, 3)), 'notes' => ['كسر أثناء النقل', 'تلف بالرطوبة', 'عيب مصنعي', 'منتهي'][mt_rand(0, 3)]];
            }
            if ($lines) {
                $this->op('إتلاف بضاعة', fn () => $docs->postDamage(['doc_date' => $this->today, 'warehouse_id' => $wh->id, 'notes' => 'تالف نهاية السنة', 'lines' => $lines]), 'تالف نهاية السنة');
            }
            $this->loadStock();
            $lines = [];
            $short = 0;
            $over = 0;
            foreach ($this->pick($w, ['كفرات', 'حمايات شاشة', 'شواحن', 'كوابل', 'سماعات', 'إكسسوارات', 'قطع غيار', 'هواتف'], 60) as $id) {
                $q = $this->qty[$wh->id][$id];
                $d = $this->items[$id]->category->name === 'هواتف' ? (mt_rand(1, 100) <= 10 ? -1 : 0) : mt_rand(-3, 2);
                $d < 0 ? $short++ : ($d > 0 ? $over++ : null);
                $lines[] = ['item_id' => $id, 'counted_qty' => max(0, $q + $d)];
            }
            $this->op('جرد نهاية السنة (عجز وفائض)', fn () => $docs->postAdjustment(['doc_date' => $this->today, 'warehouse_id' => $wh->id, 'notes' => "جرد نهاية السنة: {$short} عجز، {$over} فائض", 'lines' => $lines]));
        }
        $c = app(\App\Services\Finance\CustodyService::class);
        foreach ($this->custody as $acc) {
            $bal = $c->balance($acc);
            if ($bal > 0) {
                $this->op('عهدة: رد الباقي', fn () => $c->move('refund', $acc, ['date' => $this->today, 'amount' => Money::fromMinor($bal), 'account_id' => $this->acc('110301'), 'notes' => 'تسوية العهدة نهاية السنة'], $this->u['admin']));
            }
        }
    }

    // ───────────────────────────── القياس ─────────────────────────────

    private function measureReports(): array
    {
        $y = $this->year + $this->years - 1;
        $from = "{$y}-01-01";
        $to = "{$y}-12-31";
        $ledger = app(LedgerService::class);
        $st = app(StatementService::class);
        $busiest = \App\Models\StockMovement::selectRaw('item_id, COUNT(*) c')->groupBy('item_id')->orderByDesc('c')->value('item_id');
        $out = [];
        $time = function (string $name, callable $fn) use (&$out) {
            $t = microtime(true);
            $r = $fn();
            $out[$name] = ['ms' => (microtime(true) - $t) * 1000, 'result' => $r];
        };
        $time('ميزان المراجعة للسنة', fn () => count($ledger->trialBalance($from, $to)['rows'] ?? []));
        $time('قائمة الدخل للسنة', fn () => $st->income($from, $to)['net'] ?? null);
        $time('الميزانية العمومية', fn () => null !== $st->balanceSheet($to));
        $time('أستاذ الصندوق الرئيسي (سنة)', fn () => count($ledger->ledger(Account::where('code', '110301')->first(), $from, $to)['rows'] ?? []));
        $time('دفتر أستاذ أكثر صنف حركة', fn () => count(app(ItemLedgerService::class)->build(Item::find($busiest), [$this->wh['main']->id, $this->wh['second']->id], $from, $to)['rows'] ?? []));
        $f = ['from' => $from, 'to' => $to, 'branch_ids' => null, 'branch_id' => null, 'warehouse_ids' => [], 'category_id' => null, 'kind' => null, 'q' => null];
        $time('تقرير الأرباح حسب الصنف (سنة)', fn () => app(\App\Services\Reports\SalesAnalysisService::class)->byItem($f)->count());
        $time('تقرير الأرباح حسب القسم (سنة)', fn () => app(\App\Services\Reports\SalesAnalysisService::class)->byCategory(app(\App\Services\Reports\SalesAnalysisService::class)->byItem($f))->count());
        $time('قائمة الضمانات السارية', fn () => \App\Models\Warranty::where('status', 'active')->where('end_date', '>=', $to)->count());
        $checker = app(IntegrityChecker::class);
        $time('فحص سلامة المنظومة', fn () => $checker->run());
        $out['__passed'] = $checker->passed();

        return $out;
    }

    private function counts(): array
    {
        $t = fn ($table) => DB::table($table)->count();

        return [
            'فواتير المبيعات' => $t('sales_invoices'), 'أسطر فواتير المبيعات' => $t('sales_invoice_lines'), 'مرتجعات المبيعات' => $t('sales_returns'),
            'فواتير المشتريات والاستيراد' => $t('purchase_invoices'), 'مردودات المشتريات' => $t('purchase_returns'), 'مستندات المخزون' => $t('stock_documents'),
            'حركات المخزون' => $t('stock_movements'), 'القيود اليومية' => $t('journal_entries'), 'أسطر القيود' => $t('journal_lines'),
            'الورديات' => $t('shifts'), 'سندات الصرف والقبض' => $t('vouchers'), 'أجهزة الصيانة' => $t('maintenance_jobs'),
            'طلبات التوصيل' => $t('delivery_orders'), 'قبض العملاء' => $t('customer_receipts'), 'سداد الموردين' => $t('supplier_payments'),
            'كشوف المرتبات' => $t('payrolls'), 'سجل التدقيق' => $t('audit_logs'),
        ];
    }

    // ───────────────────────────── أدوات ─────────────────────────────

    private function op(string $name, callable $fn, ?string $detail = null)
    {
        $key = $name;
        $this->stats[$key] ??= ['n' => 0, 'ms' => 0.0, 'err' => 0, 'msgs' => [], 'detail' => []];
        $t = microtime(true);
        try {
            $r = $fn();
            $this->stats[$key]['n']++;
            if ($detail) {
                $this->stats[$key]['detail'][$detail] = ($this->stats[$key]['detail'][$detail] ?? 0) + 1;
            }

            return $r ?? true;
        } catch (\Throwable $e) {
            $this->stats[$key]['err']++;
            $msg = ($e instanceof AccountingException ? '' : class_basename($e).': ').mb_substr($e->getMessage(), 0, 220);
            $msg = preg_replace('/\d+(\.\d+)?/', '#', $msg);
            $this->stats[$key]['msgs'][$msg] = ($this->stats[$key]['msgs'][$msg] ?? 0) + 1;
            if (! $e instanceof AccountingException && count($this->stats[$key]['msgs']) === 1 && $this->stats[$key]['err'] === 1) {
                $this->say('  ✗ '.$name.' ['.$this->today.']: '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
            }

            return null;
        } finally {
            $this->stats[$key]['ms'] += (microtime(true) - $t) * 1000;
        }
    }

    private function count(string $name): int
    {
        return $this->stats[$name]['n'] ?? 0;
    }

    private function at(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when));
        $this->today = substr($when, 0, 10);
    }

    private function rate(): string
    {
        return $this->rates[$this->today] ?? (string) ExchangeRate::rateFor('USD', $this->today);
    }

    private function acc(string $key): int
    {
        static $cache = [];

        return $cache[$key] ??= (int) (Account::where('system_key', $key)->value('id') ?? Account::where('code', $key)->value('id'));
    }

    private function once(string $key): bool
    {
        if (isset($this->done[$key])) {
            return false;
        }

        return $this->done[$key] = true;
    }

    private function loadStock(): void
    {
        $this->qty = [];
        foreach (StockBalance::get(['warehouse_id', 'item_id', 'qty']) as $b) {
            $this->qty[$b->warehouse_id][$b->item_id] = (int) $b->qty;
        }
    }

    /** يختار أصنافاً متوفرة من الأقسام المطلوبة */
    private function pick(string $w, array $cats, int $n): array
    {
        $whId = $this->wh[$w]->id;
        if ($this->big) {
            // آلاف الأصناف: عينة عشوائية من أصناف الأقسام بدل المرور على الكل
            $pool = [];
            foreach ($cats as $c) {
                array_push($pool, ...($this->byCat[$c] ?? []));
            }
            $ids = [];
            for ($t = 0; $t < 40 && count($ids) < $n && $pool; $t++) {
                $id = $pool[mt_rand(0, count($pool) - 1)];
                if (($this->qty[$whId][$id] ?? 0) > 0 && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }

            return $ids;
        }
        $ids = [];
        foreach ($this->items as $id => $item) {
            if (in_array($item->category->name, $cats, true) && ($this->qty[$whId][$id] ?? 0) > 0) {
                $ids[] = $id;
            }
        }
        shuffle($ids);

        return array_slice($ids, 0, $n);
    }

    private function consume(int $whId, array $lines): void
    {
        foreach ($lines as $l) {
            $this->qty[$whId][$l['item_id']] = ($this->qty[$whId][$l['item_id']] ?? 0) - $l['qty'];
            $this->sold[$whId][$l['item_id']] = ($this->sold[$whId][$l['item_id']] ?? 0) + $l['qty'];
        }
    }

    private function poisson(float $lambda): int
    {
        if ($lambda <= 0) {
            return 0;
        }
        $l = exp(-$lambda);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= mt_rand() / mt_getrandmax();
        } while ($p > $l);

        return $k - 1;
    }

    private function say(string $s): void
    {
        if ($this->log) {
            ($this->log)($s);
        }
    }
}
