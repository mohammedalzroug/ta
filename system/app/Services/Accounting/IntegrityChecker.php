<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\Branch;
use App\Models\DeliveryCompany;
use App\Models\DeliveryOrder;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Finance\StatementService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * فحص سلامة المنظومة على البيانات الحالية (يُشغَّل من شاشة «فحص سلامة المنظومة» أو أمر shop:simulate أو الاختبارات).
 * كل الفحوص باستعلامات تجميعية حتى تعمل بسرعة مع عشرات آلاف الحركات.
 *
 * @phpstan-type Check array{key:string, title:string, ok:bool, details:list<string>, ms:int}
 */
class IntegrityChecker
{
    /** @var list<array{key:string, title:string, ok:bool, details:list<string>, ms:int}> */
    private array $results = [];

    public function __construct(private LedgerService $ledger, private StatementService $statements) {}

    /** @return list<array{key:string, title:string, ok:bool, details:list<string>, ms:int}> */
    public function run(): array
    {
        $this->results = [];
        $this->sumsCache = null;
        $m = fn ($v) => Money::toMinor($v);
        $today = now()->toDateString();
        $branches = Branch::orderBy('id')->get();

        $this->check('entries', 'كل قيد متوازن (المدين = الدائن)', function () use ($m) {
            $bad = JournalLine::query()->select('journal_entry_id', DB::raw('SUM(debit) d'), DB::raw('SUM(credit) c'))->groupBy('journal_entry_id')
                ->get()->filter(fn ($r) => $m($r->d) !== $m($r->c));
            $empty = JournalEntry::doesntHave('lines')->count();

            return array_merge($bad->take(10)->map(fn ($r) => 'القيد رقم '.$r->journal_entry_id.' غير متوازن')->all(), $empty ? ["{$empty} قيد بلا سطور"] : []);
        });

        $this->check('accounts', 'الحركات على حسابات فرعية فقط، والدولار على حسابات الدولار فقط', function () {
            $out = [];
            if ($n = JournalLine::whereIn('account_id', Account::where('is_group', true)->select('id'))->count()) {
                $out[] = "{$n} سطر على حساب تجميعي";
            }
            if ($n = JournalLine::whereNotIn('account_id', Account::where('currency_code', 'USD')->select('id'))
                ->where(fn ($q) => $q->where('fx_debit', '<>', 0)->orWhere('fx_credit', '<>', 0))->count()) {
                $out[] = "{$n} سطر بمبلغ دولار على حساب بالدينار";
            }

            return $out;
        });

        $this->check('trial_balance', 'ميزان المراجعة متوازن للشركة ولكل فرع', function () use ($branches, $today) {
            $from = '2000-01-01';
            $out = [];
            if (! $this->ledger->trialBalance($from, $today)['balanced']) {
                $out[] = 'ميزان المراجعة للشركة غير متوازن';
            }
            foreach ($branches as $b) {
                if (! $this->ledger->trialBalance($from, $today, [$b->id])['balanced']) {
                    $out[] = "ميزان {$b->name} غير متوازن";
                }
            }
            $ib = Account::where('system_key', 'inter_branch')->first();
            if ($ib && ($bal = $this->balance($ib->id)) !== 0) {
                $out[] = 'رصيد «جاري الفروع» على مستوى الشركة '.Money::fromMinor($bal).' وليس صفراً';
            }

            return $out;
        });

        $this->check('statements', 'الميزانية متوازنة، وصافي الربح في قائمة الدخل = الربح في الميزانية', function () use ($branches, $today) {
            $out = [];
            $bs = $this->statements->balanceSheet($today);
            if (! $bs['balanced']) {
                $out[] = 'الميزانية غير متوازنة: الأصول '.Money::fromMinor($bs['total_assets']).' ≠ '.Money::fromMinor($bs['total_liabilities'] + $bs['total_equity']);
            }
            foreach ($branches as $b) {
                if (! $this->statements->balanceSheet($today, [$b->id])['balanced']) {
                    $out[] = "ميزانية {$b->name} غير متوازنة";
                }
            }
            $openYear = \App\Models\FiscalYear::where('status', 'open')->orderBy('start_date')->first();
            if ($openYear) {
                $inc = $this->statements->income($openYear->start_date->toDateString(), $today);
                if ($inc['net'] !== $bs['profit']) {
                    $out[] = 'صافي ربح قائمة الدخل '.Money::fromMinor($inc['net']).' ≠ ربح الميزانية '.Money::fromMinor($bs['profit']);
                }
            }

            return $out;
        });

        $this->check('stock', 'أرصدة الأصناف = مجموع حركاتها، ولا يوجد رصيد سالب', function () use ($m) {
            $out = [];
            if ($n = StockBalance::where('qty', '<', 0)->count()) {
                $out[] = "{$n} صنف برصيد سالب";
            }
            $mv = DB::table('stock_movements')->select('item_id', 'warehouse_id', DB::raw('SUM(qty) q'), DB::raw('SUM(cost_avg) v'))
                ->groupBy('item_id', 'warehouse_id')->get()->keyBy(fn ($r) => $r->item_id.'-'.$r->warehouse_id);
            foreach (StockBalance::all(['item_id', 'warehouse_id', 'qty', 'avg_value']) as $sb) {
                $r = $mv[$sb->item_id.'-'.$sb->warehouse_id] ?? null;
                if ((int) $sb->qty !== (int) ($r->q ?? 0) || $m($sb->avg_value) !== $m($r->v ?? 0)) {
                    $out[] = "الصنف {$sb->item_id} في المستودع {$sb->warehouse_id}: الرصيد لا يطابق الحركات";
                }
                if ((int) $sb->qty === 0 && $m($sb->avg_value) !== 0) {
                    $out[] = "الصنف {$sb->item_id} في المستودع {$sb->warehouse_id}: كمية صفر وله قيمة";
                }
                if (count($out) > 10) {
                    break;
                }
            }

            return $out;
        });

        $this->check('inventory_gl', 'حساب المخزون في كل فرع = تقييم المخزون', function () use ($branches, $m) {
            $out = [];
            foreach ($branches as $b) {
                $acc = Account::where('system_key', "inventory.branch.{$b->id}")->first();
                if (! $acc) {
                    continue;
                }
                $stock = $m(StockBalance::whereIn('warehouse_id', Warehouse::where('branch_id', $b->id)->select('id'))->sum('avg_value'));
                $gl = $this->balance($acc->id);
                if ($stock !== $gl) {
                    $out[] = "{$b->name}: الدفاتر ".Money::fromMinor($gl).' والمخزون '.Money::fromMinor($stock);
                }
            }

            return $out;
        });

        $this->check('documents', 'كل مستند مرحّل له قيد يومية', function () {
            $out = [];
            foreach (['sales_invoices' => 'فواتير المبيعات', 'sales_returns' => 'مرتجعات المبيعات', 'customer_receipts' => 'سندات القبض من العملاء',
                'purchase_returns' => 'مردودات المشتريات', 'supplier_payments' => 'سداد الموردين', 'vouchers' => 'السندات', 'payrolls' => 'كشوف المرتبات',
                'card_settlements' => 'تسويات البطاقات', 'delivery_settlements' => 'تحصيل التوصيل'] as $t => $label) {
                $q = DB::table($t)->whereNull('journal_entry_id');
                if ($t === 'sales_invoices') {
                    $q->where('status', 'posted');
                }
                if ($t === 'payrolls') {
                    $q->where('status', '<>', 'draft');
                }
                if ($n = $q->count()) {
                    $out[] = "{$n} من {$label} بدون قيد";
                }
            }
            if ($n = DB::table('stock_documents')->whereNull('journal_entry_id')->where('total_cost', '<>', 0)->where('type', '<>', 'transfer')->count()) {
                $out[] = "{$n} مستند مخزون بقيمة بدون قيد";
            }
            if ($n = DB::table('purchase_invoices')->whereNull('journal_entry_id')->where('status', '<>', 'cancelled')->where('kind', 'local')->count()) {
                $out[] = "{$n} فاتورة شراء محلية بدون قيد";
            }

            return $out;
        });

        $this->check('money', 'الصناديق والخزائن والعهد غير سالبة، وحسابات الدولار متسقة', function () {
            $out = [];
            $all = Account::query()->get(['id', 'parent_id']);
            $ids = array_merge(Account::bySystemKey('cash_lyd')->descendantIds($all), Account::bySystemKey('usd_safes')->descendantIds($all),
                Account::where('system_key', 'custodies')->exists() ? Account::bySystemKey('custodies')->descendantIds($all) : []);
            $sums = $this->sums();
            foreach (Account::whereIn('id', $ids)->where('is_group', false)->get() as $a) {
                [$fx, $base] = $sums[$a->id] ?? [0, 0];
                if (($a->currency_code === 'USD' ? $fx : $base) < 0) {
                    $out[] = "{$a->name}: رصيد سالب";
                }
            }
            foreach (Account::where('currency_code', 'USD')->where('is_group', false)->get() as $a) {
                [$fx, $base] = $sums[$a->id] ?? [0, 0];
                $sign = $a->isDebitNature() ? 1 : -1;
                [$fx, $base] = [$sign * $fx, $sign * $base];
                if ($fx === 0 && $base !== 0) {
                    $out[] = "{$a->name}: رصيد الدولار صفر وبالدينار ".Money::fromMinor($base).' (فرق صرف غير مقيد)';
                } elseif ($fx !== 0 && ($fx > 0) !== ($base > 0)) {
                    $out[] = "{$a->name}: إشارة الدولار تخالف الدينار";
                }
            }

            return $out;
        });

        $this->check('parties', 'لكل عميل ومورد حساب مستقل', function () {
            $out = [];
            foreach (['customers' => 'العملاء', 'suppliers' => 'الموردين'] as $t => $label) {
                $dups = DB::table($t)->select('account_id')->groupBy('account_id')->havingRaw('COUNT(*) > 1')->count();
                if ($dups) {
                    $out[] = "{$dups} حساب مشترك بين أكثر من طرف في {$label}";
                }
            }

            return $out;
        });

        $this->check('shifts', 'الورديات المقفلة: البداية + الحركات − المرحّل = الفكة المتروكة', function () use ($m) {
            $out = [];
            // استعلام واحد مجمّع لكل الورديات: حركات خزينة الوردية (دينار) وخزينة دولارها في القيود المنسوبة إليها
            $sums = JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
                ->join('shifts as s', 's.id', '=', 'e.shift_id')->where('s.status', 'closed')
                ->selectRaw('s.id sid, SUM(CASE WHEN journal_lines.account_id = s.cash_account_id THEN journal_lines.debit - journal_lines.credit ELSE 0 END) cash,
                    SUM(CASE WHEN journal_lines.account_id = s.usd_account_id THEN journal_lines.fx_debit - journal_lines.fx_credit ELSE 0 END) usd')
                ->groupBy('s.id')->get()->keyBy('sid');
            foreach (Shift::where('status', 'closed')->whereNotNull('opening_cash')->get() as $s) {
                $row = $sums[$s->id] ?? null;
                if ($m($s->opening_cash) + $m($row->cash ?? 0) !== $m($s->float_left ?? 0)) {
                    $out[] = "الوردية {$s->number}: النقد لا يتطابق بعد الإقفال";
                }
                if ($s->usd_account_id && $s->counted_usd !== null && $m($s->opening_usd ?? 0) + $m($row->usd ?? 0) !== 0) {
                    $out[] = "الوردية {$s->number}: الدولار لا يتطابق بعد الإقفال";
                }
                if (count($out) > 10) {
                    break;
                }
            }

            return $out;
        });

        $this->check('delivery', 'رصيد كل شركة توصيل = طلبياتها غير المحصّلة', function () use ($m) {
            $out = [];
            foreach (DeliveryCompany::all() as $co) {
                $open = (int) DeliveryOrder::where('delivery_company_id', $co->id)->whereIn('status', ['pending', 'delivered'])->get()->sum(fn ($o) => $m($o->amount));
                $bal = $this->balance($co->account_id);
                if ($open !== $bal) {
                    $out[] = "{$co->name}: الحساب ".Money::fromMinor($bal).' والطلبيات المفتوحة '.Money::fromMinor($open);
                }
            }

            return $out;
        });

        return $this->results;
    }

    public function passed(): bool
    {
        return collect($this->results)->every(fn ($r) => $r['ok']);
    }

    private function check(string $key, string $title, callable $fn): void
    {
        $t = microtime(true);
        try {
            $details = $fn();
        } catch (\Throwable $e) {
            $details = ['خطأ أثناء الفحص: '.$e->getMessage()];
        }
        $this->results[] = ['key' => $key, 'title' => $title, 'ok' => ! $details, 'details' => array_values($details), 'ms' => (int) round((microtime(true) - $t) * 1000)];
    }

    /** رصيد الحساب بالدينار في اتجاه طبيعته */
    private function balance(int $accountId): int
    {
        $a = Account::find($accountId);
        [, $base] = $this->sums()[$accountId] ?? [0, 0];

        return $a && $a->isDebitNature() ? $base : -$base;
    }

    private ?array $sumsCache = null;

    /** @return array<int, array{0:int, 1:int}> [fx مدين−دائن, base مدين−دائن] */
    private function sums(): array
    {
        return $this->sumsCache ??= JournalLine::query()->select('account_id', DB::raw('SUM(debit) d'), DB::raw('SUM(credit) c'), DB::raw('SUM(fx_debit) fd'), DB::raw('SUM(fx_credit) fc'))
            ->groupBy('account_id')->get()->mapWithKeys(fn ($r) => [$r->account_id => [Money::toMinor($r->fd) - Money::toMinor($r->fc), Money::toMinor($r->d) - Money::toMinor($r->c)]])->all();
    }
}
