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

    public function __construct(private int $seed = 2025) {}

    public function run(int $year, float $scale = 1.0, int $every = 1, int $newYearDays = 10): array
    {
        mt_srand($this->seed);
        $this->year = $year;
        $this->scale = max(0.05, $scale);
        $this->every = max(1, $every);
        $this->newYearDays = $newYearDays;
        $started = microtime(true);
        try {
            $this->setup();
            $day = Carbon::create($year, 1, 1);
            $end = Carbon::create($year, 12, 31);
            $i = 0;
            while ($day->lte($end)) {
                if ($i % $this->every === 0 || $day->isLastOfMonth()) {
                    $this->simulateDay($day->copy());
                }
                if ($day->isLastOfMonth()) {
                    $this->say(sprintf('  %s: %s فاتورة بيع حتى الآن', $day->format('Y-m'), number_format($this->count('بيع نقطة البيع') + $this->count('بيع جملة'))));
                }
                $day->addDay();
                $i++;
            }
            $this->closeYear();
            for ($k = 0; $k < $this->newYearDays; $k++) {
                $this->simulateDay(Carbon::create($year + 1, 1, 1)->addDays($k));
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
        Auth::login($this->u['admin']);

        FiscalYear::firstOrCreate(['name' => (string) $y], ['start_date' => "{$y}-01-01", 'end_date' => "{$y}-12-31", 'status' => 'open', 'valuation_method' => 'average']);
        FiscalYear::firstOrCreate(['name' => (string) ($y + 1)], ['start_date' => ($y + 1).'-01-01', 'end_date' => ($y + 1).'-12-31', 'status' => 'open', 'valuation_method' => 'average']);

        // سعر صرف يومي: مسار عشوائي بين 6.9 و 7.9
        $r = 7.20;
        $rows = [];
        $d = Carbon::create($y, 1, 1);
        $last = Carbon::create($y + 1, 1, 31);
        while ($d->lte($last)) {
            $r = max(6.9, min(7.9, $r + (mt_rand(-100, 104) / 10000)));
            $this->rates[$d->toDateString()] = number_format($r, 4, '.', '');
            $rows[] = ['currency_code' => 'USD', 'rate_date' => $d->toDateString(), 'rate' => number_format($r, 4, '.', ''), 'created_by' => $this->u['admin']->id,
                'created_at' => now(), 'updated_at' => now()];
            $d->addDay();
        }
        ExchangeRate::where('currency_code', 'USD')->whereBetween('rate_date', ["{$y}-01-01", ($y + 1).'-01-31'])->delete();
        foreach (array_chunk($rows, 200) as $chunk) {
            ExchangeRate::insert($chunk);
        }

        $this->op('موظفون وفنيون', function () use ($main, $second) {
            $e = app(EmployeeService::class);
            $this->emp['cashier1'] = $e->create(['name' => 'علي الكاشير', 'phone' => '0911230001', 'job_title' => 'كاشير', 'branch_id' => $main->id, 'user_id' => $this->u['cashier1']->id, 'base_salary' => 1500]);
            $this->emp['cashier3'] = $e->create(['name' => 'سارة الكاشير', 'phone' => '0911230006', 'job_title' => 'كاشير', 'branch_id' => $main->id, 'user_id' => $this->u['cashier3']->id, 'base_salary' => 1400]);
            $this->emp['cashier2'] = $e->create(['name' => 'خالد الكاشير', 'phone' => '0921230002', 'job_title' => 'كاشير', 'branch_id' => $second->id, 'user_id' => $this->u['cashier2']->id, 'base_salary' => 1400]);
            $this->emp['wholesale1'] = $e->create(['name' => 'مراد بائع الجملة', 'phone' => '0911230003', 'job_title' => 'بائع جملة', 'branch_id' => $main->id, 'user_id' => $this->u['wholesale1']->id, 'base_salary' => 1800]);
            $this->emp['tech'] = $e->create(['name' => 'أسامة الفني', 'phone' => '0911230004', 'job_title' => 'فني صيانة', 'branch_id' => $main->id, 'user_id' => $this->u['tech1']->id,
                'base_salary' => 1000, 'is_technician' => true, 'technician_rate' => 40]);
            $this->emp['soft'] = $e->create(['name' => 'يوسف فني البرمجة', 'phone' => '0911230005', 'job_title' => 'فني برمجة وتركيب', 'branch_id' => $main->id,
                'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 30]);
            $this->emp['store'] = $e->create(['name' => 'عمر أمين المخزن', 'phone' => '0911230007', 'job_title' => 'أمين مخزن', 'branch_id' => $main->id,
                'user_id' => $this->u['purchaser1']->id, 'base_salary' => 1300]);
        });

        $this->openingEntry();
        $this->items();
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
            $add = function ($c, $name, $dr, $cr, $usd = '', $party = '', $phone = '') use (&$rows) {
                $rows[] = [$c, $name, $dr, $cr, $usd, '', $party, $phone];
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
        foreach (Item::with('category')->get() as $item) {
            $this->items[$item->id] = $item;
        }
    }

    // ───────────────────────────── اليوم ─────────────────────────────

    private function simulateDay(Carbon $day): void
    {
        $this->at($day->toDateString().' 09:00');
        $this->loadStock();
        $friday = $day->isFriday();
        // عند محاكاة يوم من كل N أيام يمثّل اليوم مبيعات الأيام التي يغطيها (حتى تبقى السنة واقعية)
        $f = ($friday ? 0.5 : 1.0) * ($day->year === $this->year ? $this->every : 1);

        $this->morning();
        // نقطة البيع: كاشيران في الرئيسي وكاشير في الفرع الثاني
        foreach ([['cashier1', 'main', 12], ['cashier3', 'main', 10], ['cashier2', 'second', 11]] as [$u, $w, $avg]) {
            $n = $this->poisson($avg * $this->scale * $f);
            for ($k = 0; $k < $n; $k++) {
                $this->at($day->toDateString().sprintf(' %02d:%02d', 10 + intdiv($k * 10, max(1, $n)), mt_rand(0, 59)));
                $this->posSale($this->u[$u], $w);
            }
        }
        // الجملة
        $n = $this->poisson(3 * $this->scale * $f);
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
                $lines[$id] = ['item_id' => $id, 'qty' => 1];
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
        if ($this->once("reorder.{$week}")) {
            $this->replenish();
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
        if ($day->month === 12 && $day->year === $this->year) {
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
                    $buy[$w][$byCat[$item->category->name] ?? 'مؤسسة النور للإكسسوارات'][] = ['item_id' => $id, 'qty' => $need,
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

    private function closeYear(): void
    {
        $y = $this->year;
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

    // ───────────────────────────── القياس ─────────────────────────────

    private function measureReports(): array
    {
        $y = $this->year;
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
