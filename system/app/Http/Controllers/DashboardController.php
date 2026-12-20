<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Customer;
use App\Models\Item;
use App\Models\JournalLine;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Accounting\LedgerService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public const PERIODS = ['today' => 'اليوم', 'week' => 'هذا الأسبوع', 'month' => 'هذا الشهر', 'year' => 'هذه السنة'];

    public function __invoke(Request $request, LedgerService $ledger)
    {
        $user = $request->user();
        // موظف المبيعات يدخل مباشرة إلى نقطة البيع
        if ($user->can('sales.pos') && ! $user->canAny(['sales.view', 'journal.view', 'purchases.view', 'inventory.view', 'reports.ledger'])) {
            return redirect()->route('sales.create', 'pos');
        }
        $branchIds = $user->allowedBranchIds();
        $today = now()->toDateString();

        $branches = Branch::active()->when($branchIds, fn ($q) => $q->whereIn('id', $branchIds))->orderBy('code')->get();
        $cash = [];
        if ($user->hasPermission('reports.ledger')) {
            foreach ($branches as $b) {
                $acc = Account::where('system_key', "cash_lyd.branch.{$b->id}")->first();
                if ($acc) {
                    $cash[] = ['branch' => $b, 'account' => $acc, 'balance' => $ledger->balance($acc)];
                }
            }
        }
        $usdSafe = null;
        if ($user->hasPermission('reports.ledger') && $user->canAccessAllBranches()) {
            $acc = Account::where('system_key', 'usd_safe')->first();
            if ($acc) {
                $b = app(\App\Services\Purchasing\TreasuryService::class)->balance($acc);
                $usdSafe = ['account' => $acc, 'lyd' => \App\Support\Money::fromMinor($b['base']), 'usd' => \App\Support\Money::fromMinor($b['fx'])];
            }
        }

        // ===== الفترة والفرع =====
        $period = $request->query('period', 'today');
        [$from, $to] = match ($period) {
            'week' => [now()->startOfWeek(\Carbon\Carbon::SATURDAY)->toDateString(), $today],
            'month' => [now()->startOfMonth()->toDateString(), $today],
            'year' => [now()->startOfYear()->toDateString(), $today],
            'custom' => [$request->date('from')?->toDateString() ?? $today, $request->date('to')?->toDateString() ?? $today],
            default => [$today, $today],
        };
        if (! isset(self::PERIODS[$period]) && $period !== 'custom') {
            $period = 'today';
        }
        $branchId = (int) $request->query('branch_id') ?: null;
        if ($branchId && $branchIds && ! in_array($branchId, $branchIds, true)) {
            $branchId = null;
        }
        $scope = fn ($q) => $q->when($branchId, fn ($w) => $w->where('branch_id', $branchId))
            ->when(! $branchId && $branchIds, fn ($w) => $w->whereIn('branch_id', $branchIds));

        // ===== بطاقات المؤشرات حسب الصلاحية =====
        $cards = [];
        $range = ['from' => $from, 'to' => $to];
        if ($user->can('sales.view')) {
            $sales = SalesInvoice::where('status', '!=', 'cancelled')->whereDateBetween('invoice_date', $from, $to)->when(true, $scope);
            $returns = SalesReturn::whereDateBetween('return_date', $from, $to)->when(true, $scope);
            $cards[] = ['key' => 'sales', 'label' => 'المبيعات', 'icon' => 'bi-bag-check', 'color' => 'green', 'value' => (clone $sales)->sum('total_base'),
                'sub' => (clone $sales)->count().' فاتورة', 'url' => route('sales.index', $period === 'today' ? ['date' => $today] : [])];
            $cards[] = ['key' => 'sales_returns', 'label' => 'مرتجع المبيعات', 'icon' => 'bi-arrow-return-right', 'color' => 'orange', 'value' => (clone $returns)->sum('total_base'),
                'sub' => (clone $returns)->count().' مرتجع', 'url' => route('sales-returns.index')];
            if ($user->can('inventory.costs') && $user->can('reports.sales')) {
                $profit = (clone $sales)->sum(\DB::raw('total_base - cost_total')) - (clone $returns)->sum(\DB::raw('total_base - cost_total'));
                $cards[] = ['key' => 'profit', 'label' => 'مجمل الربح', 'icon' => 'bi-graph-up-arrow', 'color' => 'teal', 'value' => $profit,
                    'sub' => 'المبيعات − التكلفة − المرتجع', 'url' => route('reports.sales', $range)];
            }
        }
        if ($user->can('purchases.view')) {
            $purch = PurchaseInvoice::where('status', '!=', 'cancelled')->whereDateBetween('invoice_date', $from, $to)->when(true, $scope);
            $pret = PurchaseReturn::whereDateBetween('return_date', $from, $to)->when(true, $scope);
            $cards[] = ['key' => 'purchases', 'label' => 'المشتريات', 'icon' => 'bi-cart-check', 'color' => 'blue', 'value' => (clone $purch)->sum('subtotal_base'),
                'sub' => (clone $purch)->count().' فاتورة', 'url' => route('purchases.index')];
            $cards[] = ['key' => 'purchase_returns', 'label' => 'مردود المشتريات', 'icon' => 'bi-box-arrow-left', 'color' => 'purple', 'value' => (clone $pret)->sum('total_base'),
                'sub' => (clone $pret)->count().' مردود', 'url' => route('purchase-returns.index')];
        }
        // الأرصدة المفتوحة (لكل الشركة، لا تتأثر بالفترة)
        $balanceOf = fn ($ids, $sign) => $sign * (float) JournalLine::whereIn('account_id', $ids)->sum(\DB::raw('debit - credit'));
        if ($user->can('customers.view') && $user->can('reports.sales')) {
            $cards[] = ['key' => 'receivables', 'label' => 'ديون العملاء', 'icon' => 'bi-person-lines-fill', 'color' => 'red', 'value' => $balanceOf(Customer::pluck('account_id'), 1),
                'sub' => 'الرصيد المستحق الآن', 'url' => route('reports.customer-aging')];
        }
        if ($user->can('suppliers.view') && $user->can('reports.purchases')) {
            $cards[] = ['key' => 'payables', 'label' => 'مستحقات الموردين', 'icon' => 'bi-truck', 'color' => 'brown', 'value' => $balanceOf(Supplier::pluck('account_id'), -1),
                'sub' => 'غير مسدد الآن', 'url' => route('reports.supplier-aging')];
        }

        // ===== تنبيه المخزون: أصناف وصلت للحد الأدنى =====
        $alerts = collect();
        if ($user->can('inventory.view')) {
            $whIds = Warehouse::allowedFor($user)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->pluck('id');
            $qty = StockBalance::whereIn('warehouse_id', $whIds)->groupBy('item_id')->selectRaw('item_id, SUM(qty) q')->pluck('q', 'item_id');
            $alerts = Item::where('is_active', true)->where('min_qty', '>', 0)->orderBy('name')->get()
                ->map(fn ($i) => ['item' => $i, 'qty' => (float) ($qty[$i->id] ?? 0)])
                ->filter(fn ($a) => $a['qty'] <= (float) $a['item']->min_qty)->sortBy('qty')->take(12)->values();
        }

        return view('dashboard', [
            'cards' => $cards, 'alerts' => $alerts, 'period' => $period, 'from' => $from, 'to' => $to, 'branchId' => $branchId, 'branches' => $branches,
            'todayRate' => ExchangeRate::where('currency_code', 'USD')->whereDate('rate_date', $today)->first(),
            'lastRate' => ExchangeRate::latestFor('USD'),
            'fiscalYear' => FiscalYear::current(),
            'cash' => $cash,
            'usdSafe' => $usdSafe,
            'recent' => $user->hasPermission('journal.view')
                ? JournalEntry::with('branch')->when($branchIds, fn ($q) => $q->whereIn('branch_id', $branchIds))->latest('id')->limit(6)->get()
                : collect(),
        ]);
    }
}
