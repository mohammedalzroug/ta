<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\DeliveryCompany;
use App\Models\DeliveryOrder;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\LedgerService;
use App\Services\Finance\ClosingService;
use App\Services\Finance\StatementService;
use App\Services\Purchasing\TreasuryService;
use App\Services\Staff\ShiftService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * فحص سلامة المنظومة كاملة بعد البيانات التجريبية (شراء، استيراد، بيع، مرتجعات، ورديات، توصيل، صيانة، سندات، مرتبات، إعادة تقييم):
 * توازن القيود والميزان، تطابق المخزون مع حساباته، تطابق الأرصدة الفرعية، وسلامة الإقفالات وأسعار الصرف.
 */
class SystemIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function bal(Account $a): array
    {
        $b = app(TreasuryService::class)->balance($a);

        return [$b['fx'], $b['base']];
    }

    public function test_every_entry_is_balanced_and_trial_balance_balances(): void
    {
        $bad = JournalLine::query()->select('journal_entry_id', DB::raw('SUM(debit) d'), DB::raw('SUM(credit) c'))->groupBy('journal_entry_id')->get()
            ->filter(fn ($r) => Money::toMinor($r->d) !== Money::toMinor($r->c));
        $this->assertCount(0, $bad, 'قيود غير متوازنة: '.$bad->pluck('journal_entry_id')->implode(','));
        $this->assertSame(0, JournalEntry::doesntHave('lines')->count(), 'قيود بدون سطور');
        // لا حركة على حساب تجميعي
        $this->assertSame(0, JournalLine::whereIn('account_id', Account::where('is_group', true)->pluck('id'))->count());
        // سطور الدولار تحمل المبلغين، والدينار لا تحمل مبلغ أجنبي
        $usd = Account::where('currency_code', 'USD')->pluck('id');
        $this->assertSame(0, JournalLine::whereNotIn('account_id', $usd)->where(fn ($q) => $q->where('fx_debit', '<>', 0)->orWhere('fx_credit', '<>', 0))->count());
        $ib = Account::bySystemKey('inter_branch');
        $this->assertSame(0, $this->bal($ib)[1], 'حساب جاري الفروع لا يتصفّر على مستوى الشركة');
        $this->assertGreaterThan(0, JournalLine::where('account_id', $ib->id)->count());
        $this->assertSame(0, JournalLine::whereNull('branch_id')->whereIn('journal_entry_id', JournalLine::whereNotNull('branch_id')->pluck('journal_entry_id'))->count(), 'سطور بلا فرع في قيود فروع');
        $tb = app(LedgerService::class)->trialBalance(now()->subYear()->toDateString(), now()->toDateString());
        $this->assertTrue($tb['balanced'], 'ميزان المراجعة غير متوازن');
        foreach (Branch::pluck('id') as $b) {
            $this->assertTrue(app(LedgerService::class)->trialBalance(now()->subYear()->toDateString(), now()->toDateString(), [$b])['balanced'], "ميزان الفرع {$b} غير متوازن");
        }
    }

    public function test_balance_sheet_and_income_statement_agree(): void
    {
        $st = app(StatementService::class);
        $bs = $st->balanceSheet(now()->toDateString());
        foreach (Branch::pluck('id') as $b) {
            $this->assertTrue($st->balanceSheet(now()->toDateString(), [$b])['balanced'], "ميزانية الفرع {$b} غير متوازنة");
        }
        $this->assertTrue($bs['balanced'], 'الميزانية غير متوازنة: أصول '.$bs['total_assets'].' ≠ '.($bs['total_liabilities'] + $bs['total_equity']));
        $inc = $st->income(now()->subYears(5)->toDateString(), now()->toDateString());
        $this->assertSame($bs['profit'], $inc['net'], 'صافي الربح في قائمة الدخل يختلف عن الميزانية');
        $this->assertGreaterThan(0, $inc['net_sales']);
        $this->assertGreaterThan(0, $inc['cogs']);
    }

    public function test_inventory_ledger_matches_stock_per_branch(): void
    {
        $this->assertSame(0, StockBalance::where('qty', '<', 0)->count(), 'رصيد مخزون سالب');
        foreach (StockBalance::all() as $sb) {
            $mv = StockMovement::where('item_id', $sb->item_id)->where('warehouse_id', $sb->warehouse_id);
            $this->assertSame((int) $sb->qty, (int) (clone $mv)->sum('qty'), "كمية الصنف {$sb->item_id} لا تطابق حركاته");
            $this->assertSame(Money::toMinor($sb->avg_value), Money::toMinor((clone $mv)->sum('cost_avg')), "قيمة الصنف {$sb->item_id} لا تطابق حركاته");
            if ((int) $sb->qty === 0) {
                $this->assertSame(0, Money::toMinor($sb->avg_value), "صنف {$sb->item_id} كميته صفر وله قيمة");
            }
        }
        foreach (Branch::all() as $b) {
            $stock = Money::toMinor(StockBalance::whereIn('warehouse_id', Warehouse::where('branch_id', $b->id)->pluck('id'))->sum('avg_value'));
            $gl = $this->bal(Account::bySystemKey("inventory.branch.{$b->id}"))[1];
            $this->assertSame($stock, $gl, "حساب مخزون {$b->name} لا يطابق تقييم المخزون");
        }
    }

    public function test_documents_have_journal_entries(): void
    {
        foreach (['sales_invoices', 'sales_returns', 'customer_receipts', 'purchase_returns', 'supplier_payments', 'vouchers', 'payrolls', 'card_settlements', 'delivery_settlements'] as $t) {
            $q = DB::table($t)->whereNull('journal_entry_id');
            if ($t === 'sales_invoices') {
                $q->where('status', 'posted');
            }
            if ($t === 'payrolls') {
                $q->where('status', '<>', 'draft');
            }
            $this->assertSame(0, $q->count(), "مستندات بدون قيد في {$t}");
        }
        // كل قيد مستند يشير لمستند موجود
        $this->assertSame(0, JournalEntry::where('source_type', 'sale')->whereNotIn('source_id', DB::table('sales_invoices')->pluck('id'))->count());
    }

    public function test_party_balances_have_correct_sign_and_currency(): void
    {
        // خزائن الدولار والدينار لا تكون سالبة
        foreach (Account::where('is_group', false)->get()->filter(fn ($a) => in_array($a->parent?->system_key, ['cash_lyd', 'cash_usd'], true) || $a->system_key === 'usd_safe') as $a) {
            [$fx, $base] = $this->bal($a);
            $this->assertGreaterThanOrEqual(0, $a->currency_code === 'USD' ? $fx : $base, "رصيد سالب في {$a->name}");
        }
        // حساب دولار رصيده بالدولار صفر يجب أن يكون رصيده بالدينار صفراً (فرق الصرف المحقق مُقيَّد)، والإشارتان متوافقتان
        foreach (Account::where('currency_code', 'USD')->where('is_group', false)->get() as $a) {
            [$fx, $base] = $this->bal($a);
            if ($fx === 0) {
                $this->assertSame(0, $base, "{$a->name}: رصيد دولار صفر مع رصيد دينار {$base}");
            } else {
                $this->assertTrue(($fx > 0) === ($base > 0), "{$a->name}: إشارة الدولار تخالف الدينار");
            }
        }
        // كل عميل ومورد له حساب فرعي خاص به
        foreach ([\App\Models\Customer::class, \App\Models\Supplier::class] as $cls) {
            $ids = $cls::pluck('account_id');
            $this->assertSame($ids->count(), $ids->unique()->count(), "حساب مشترك بين أكثر من طرف في {$cls}");
            $this->assertSame(0, Account::whereIn('id', $ids)->where('is_group', true)->count());
        }
        $usd = Account::bySystemKey('usd_safe');
        [$fx, $base] = $this->bal($usd);
        $this->assertGreaterThan(0, $fx);
        // متوسط سعر الخزينة معقول (بين 6 و 9 دينار)
        $this->assertTrue($base / $fx > 6 && $base / $fx < 9, 'تكلفة الدولار في الخزينة غير منطقية');
    }

    public function test_shifts_reconcile(): void
    {
        $svc = app(ShiftService::class);
        $closed = Shift::where('status', 'closed')->whereNotNull('opening_cash')->get();
        $this->assertNotEmpty($closed);
        foreach ($closed as $s) {
            // رصيد الافتتاح + كل حركات الوردية (ومنها قيد الإقفال) = ما تُرك في الصندوق
            $moved = JournalLine::where('account_id', $s->cash_account_id)->whereIn('journal_entry_id', JournalEntry::where('shift_id', $s->id)->pluck('id'))
                ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();
            $end = Money::toMinor($s->opening_cash) + Money::toMinor($moved->d) - Money::toMinor($moved->c);
            $this->assertSame(Money::toMinor($s->float_left ?? 0), $end, "الوردية {$s->id} لا تتطابق بعد الإقفال");
        }
        $pending = Shift::where('status', 'submitted')->first();
        $this->assertNotNull($pending, 'الوردية المسلّمة التجريبية غير موجودة');
        $this->assertSame(Money::toMinor($pending->declared_cash), $svc->expectedCash($pending));
        // صندوق الكاشير = افتتاح + حركات ورديته (لا شيء خارج الوردية)
        [, $box] = $this->bal($pending->cashAccount);
        $this->assertSame($svc->expectedCash($pending), $box);
        // المحاسب يقفلها فيصبح الصندوق صفراً وتذهب النقدية لخزينة الإيرادات
        $safe = Account::bySystemKey("revenue_safe.branch.{$pending->branch_id}");
        $before = $this->bal($safe)[1];
        Auth::login($admin = User::where('username', 'admin')->first());
        $svc->close($pending, ['counted_cash' => Money::fromMinor($box)], $admin);
        $this->assertSame(0, $this->bal($pending->cashAccount)[1]);
        $this->assertSame($before + $box, $this->bal($safe)[1]);
    }

    public function test_delivery_company_balances_equal_open_orders(): void
    {
        $this->assertGreaterThan(0, DeliveryOrder::count());
        foreach (DeliveryCompany::all() as $co) {
            $open = DeliveryOrder::where('delivery_company_id', $co->id)->whereIn('status', ['pending', 'delivered'])->get()->sum(fn ($o) => Money::toMinor($o->amount));
            $this->assertSame($open, $this->bal($co->account)[1], "رصيد {$co->name} لا يطابق طلباته المفتوحة");
        }
        $this->assertSame(1, DeliveryOrder::where('status', 'returned')->count());
        $this->assertSame(1, DeliveryOrder::where('status', 'settled')->count());
    }

    public function test_revaluation_brings_usd_accounts_to_rate_and_keeps_balance(): void
    {
        Auth::login($admin = User::where('username', 'admin')->first());
        $usd = Account::bySystemKey('usd_safe');
        app(ClosingService::class)->revalue(now()->toDateString(), '7.5', $admin);
        [$fx, $base] = $this->bal($usd);
        $this->assertSame((int) round($fx * 7.5), $base);
        foreach (Account::where('currency_code', 'USD')->where('is_group', false)->get() as $a) {
            [$f, $b] = $this->bal($a);
            $this->assertSame((int) round($f * 7.5), $b, "{$a->name} بعد إعادة التقييم");
        }
        $this->assertTrue(app(StatementService::class)->balanceSheet(now()->toDateString())['balanced']);
        // إعادة التقييم مرة ثانية بنفس السعر لا تنتج فروقاً
        $this->assertSame([], array_values(array_filter(app(ClosingService::class)->revaluationPreview(now()->toDateString(), '7.5'), fn ($r) => $r['diff'] !== 0)));
    }

    public function test_maintenance_demo_states(): void
    {
        $jobs = \App\Models\MaintenanceJob::all();
        $this->assertGreaterThanOrEqual(4, $jobs->count());
        $delivered = $jobs->firstWhere('status', 'delivered');
        $this->assertNotNull($delivered->sales_invoice_id);
        $this->assertNotNull($delivered->invoice?->journal_entry_id ?? \App\Models\SalesInvoice::find($delivered->sales_invoice_id)->journal_entry_id);
    }

    public function test_cashiers_only_see_their_own_box(): void
    {
        $c1 = User::where('username', 'cashier1')->first();
        $c2 = User::where('username', 'cashier2')->first();
        $this->assertNotNull($c1->cash_account_id);
        $this->assertNotSame($c1->cash_account_id, $c2->cash_account_id);
        $ids = app(TreasuryService::class)->moneyAccounts($c1)->pluck('id');
        $this->assertTrue($ids->contains($c1->cash_account_id));
        $this->assertFalse($ids->contains($c2->cash_account_id));
    }

    public function test_integrity_checker_passes_on_demo_data_and_detects_tampering(): void
    {
        $checker = app(\App\Services\Accounting\IntegrityChecker::class);
        $results = $checker->run();
        $this->assertGreaterThanOrEqual(11, count($results));
        $failed = collect($results)->reject(fn ($r) => $r['ok'])->map(fn ($r) => $r['title'].': '.implode(' | ', $r['details']))->implode("\n");
        $this->assertTrue($checker->passed(), $failed);
        // عبث مباشر بقاعدة البيانات يُكتشف
        DB::table('journal_lines')->where('id', JournalLine::where('debit', '>', 0)->value('id'))->update(['debit' => DB::raw('debit + 1')]);
        DB::table('stock_balances')->where('id', StockBalance::where('qty', '>', 0)->value('id'))->update(['qty' => DB::raw('qty + 1')]);
        $bad = collect($checker->run())->reject(fn ($r) => $r['ok'])->pluck('key')->all();
        $this->assertContains('entries', $bad);
        $this->assertContains('stock', $bad);
        // الشاشة
        $this->actingAs(User::where('username', 'admin')->first())->get('/integrity')->assertOk()->assertSee('فحص سلامة المنظومة');
        $this->actingAs(User::where('username', 'cashier1')->first())->get('/integrity')->assertForbidden();
    }
}
