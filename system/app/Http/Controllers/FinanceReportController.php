<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollLine;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesInvoiceService;
use App\Models\SalesPayment;
use App\Models\SalesReturn;
use App\Models\Shift;
use App\Models\ShiftCommission;
use App\Services\Finance\StatementService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FinanceReportController extends Controller
{
    public function income(Request $request, StatementService $service)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request, now()->startOfYear());

        return view('finance.reports.income', ['r' => $service->income($from, $to, $branchIds)] + compact('from', 'to', 'branchId') + ['branches' => $this->branches()]);
    }

    public function balanceSheet(Request $request, StatementService $service)
    {
        [, $to, $branchIds, $branchId] = $this->filters($request, now()->startOfYear());

        return view('finance.reports.balance-sheet', ['r' => $service->balanceSheet($to, $branchIds), 'to' => $to, 'branchId' => $branchId, 'branches' => $this->branches()]);
    }

    public function expenses(Request $request, StatementService $service)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request, now()->startOfYear());
        $data = $service->expensesByMonth($from, $to, $branchIds);
        $months = [];
        for ($m = Carbon::parse($from)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $accounts = Account::whereIn('id', array_keys($data))->orderBy('code')->get();

        return view('finance.reports.expenses', compact('data', 'months', 'accounts', 'from', 'to', 'branchId') + ['branches' => $this->branches()]);
    }

    /** المرتبات: سنة كاملة لكل موظف حسب الشهر */
    public function payroll(Request $request)
    {
        $year = (int) ($request->query('year') ?: now()->year);
        $lines = PayrollLine::with('employee', 'payroll')->whereHas('payroll', fn ($q) => $q->where('month', 'like', "{$year}-%")->where('status', '!=', 'draft'))->get();
        $months = array_map(fn ($m) => sprintf('%d-%02d', $year, $m), range(1, 12));

        return view('finance.reports.payroll', compact('lines', 'months', 'year') + ['payrolls' => Payroll::where('month', 'like', "{$year}-%")->orderBy('month')->get()]);
    }

    /** الفنيون والعمولات وفروقات الورديات لفترة */
    public function staff(Request $request)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request, now()->startOfMonth());
        $services = SalesInvoiceService::with('employee')->whereHas('invoice', fn ($q) => $q->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to)
            ->when($branchIds, fn ($w) => $w->whereIn('branch_id', $branchIds)))->get();
        $commissions = ShiftCommission::with('rule')->whereHas('shift', fn ($q) => $q->whereDate('close_date', '>=', $from)->whereDate('close_date', '<=', $to)
            ->when($branchIds, fn ($w) => $w->whereIn('branch_id', $branchIds)))->get();
        $shifts = Shift::with('user')->where('status', 'closed')->whereDate('close_date', '>=', $from)->whereDate('close_date', '<=', $to)
            ->when($branchIds, fn ($w) => $w->whereIn('branch_id', $branchIds))->orderBy('close_date')->get();
        $m = fn ($c, $f) => $c->sum(fn ($x) => Money::toMinor($x->{$f}));
        $byEmp = [];
        foreach ($services->groupBy('employee_id') as $id => $g) {
            $byEmp[$id]['services'] = ['n' => $g->count(), 'revenue' => $m($g, 'net_total'), 'share' => $m($g, 'share_amount')];
        }
        foreach ($commissions->groupBy('employee_id') as $id => $g) {
            $byEmp[$id]['commission'] = ['n' => $g->count(), 'sales' => $m($g, 'sales'), 'amount' => $m($g, 'amount')];
        }
        $employees = Employee::whereIn('id', array_filter(array_keys($byEmp)))->get()->keyBy('id');
        $byType = $services->groupBy('service_type')->map(fn ($g, $t) => ['label' => SalesInvoiceService::TYPES[$t][0], 'n' => $g->count(), 'revenue' => $m($g, 'net_total'), 'share' => $m($g, 'share_amount')]);

        return view('finance.reports.staff', compact('byEmp', 'employees', 'byType', 'shifts', 'from', 'to', 'branchId') + ['branches' => $this->branches()]);
    }

    /** التحليلات: اتجاه المبيعات، الأقسام، طرق الدفع، الفروع، الأصناف، والربح الشهري */
    public function analytics(Request $request, StatementService $statements)
    {
        [$from, $to, $branchIds, $branchId] = $this->filters($request, now()->subDays(29));
        $inv = fn () => SalesInvoice::query()->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to)->when($branchIds, fn ($q) => $q->whereIn('branch_id', $branchIds));
        $invoices = $inv()->get(['id', 'invoice_date', 'total_base', 'cost_total', 'branch_id']);
        $returns = SalesReturn::whereDate('return_date', '>=', $from)->whereDate('return_date', '<=', $to)->when($branchIds, fn ($q) => $q->whereIn('branch_id', $branchIds))->get(['return_date', 'total_base', 'cost_total']);

        $daily = [];
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $daily[$d->toDateString()] = 0;
        }
        foreach ($invoices as $i) {
            $daily[$i->invoice_date->toDateString()] = ($daily[$i->invoice_date->toDateString()] ?? 0) + Money::toMinor($i->total_base);
        }
        foreach ($returns as $r) {
            $daily[$r->return_date->toDateString()] = ($daily[$r->return_date->toDateString()] ?? 0) - Money::toMinor($r->total_base);
        }
        $ids = $invoices->pluck('id');
        $lines = SalesInvoiceLine::with('item.category')->whereIn('sales_invoice_id', $ids)->get();
        $byCat = $lines->groupBy(fn ($l) => $l->item->category?->name ?? 'بدون قسم')->map(fn ($g) => $g->sum(fn ($l) => Money::toMinor($l->line_base)))->sortDesc();
        $svc = SalesInvoiceService::whereIn('sales_invoice_id', $ids)->get()->sum(fn ($s) => Money::toMinor($s->net_total));
        if ($svc) {
            $byCat['خدمات الصيانة والبرمجة'] = $svc;
            $byCat = $byCat->sortDesc();
        }
        $topItems = $lines->groupBy('item_id')->map(fn ($g) => ['name' => $g->first()->item->name, 'qty' => $g->sum('qty'),
            'sales' => $g->sum(fn ($l) => Money::toMinor($l->line_base)), 'profit' => $g->sum(fn ($l) => Money::toMinor($l->line_base) - Money::toMinor($l->cost_total))])
            ->sortByDesc('sales')->take(10)->values();
        $methods = SalesPayment::whereIn('sales_invoice_id', $ids)->get()->groupBy('method')
            ->map(fn ($g, $m) => $g->sum(fn ($p) => Money::toMinor($p->amount_base)))->sortDesc()
            ->mapWithKeys(fn ($v, $m) => [SalesInvoice::METHODS[$m] ?? $m => $v]);
        $branchNames = Branch::pluck('name', 'id');
        $byBranch = $invoices->groupBy('branch_id')->mapWithKeys(fn ($g, $b) => [$branchNames[$b] ?? '—' => $g->sum(fn ($i) => Money::toMinor($i->total_base))])->sortDesc();

        // الربح الشهري لآخر 12 شهراً من قائمة الدخل
        $monthly = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->startOfMonth()->subMonths($i);
            $r = $statements->income($m->toDateString(), $m->copy()->endOfMonth()->toDateString(), $branchIds);
            $monthly[$m->format('Y-m')] = ['sales' => $r['net_sales'], 'gross' => $r['gross'], 'net' => $r['net']];
        }
        while ($monthly && ! array_filter(reset($monthly))) {
            array_shift($monthly); // تخطي الأشهر الفارغة قبل بداية التشغيل
        }

        $netSales = array_sum($daily);
        $cost = $invoices->sum(fn ($i) => Money::toMinor($i->cost_total)) - $returns->sum(fn ($r) => Money::toMinor($r->cost_total));

        return view('finance.reports.analytics', compact('daily', 'byCat', 'topItems', 'methods', 'byBranch', 'monthly', 'from', 'to', 'branchId') + [
            'branches' => $this->branches(),
            'kpi' => ['sales' => $netSales, 'invoices' => $invoices->count(), 'avg' => $invoices->count() ? intdiv($invoices->sum(fn ($i) => Money::toMinor($i->total_base)), $invoices->count()) : 0,
                'gross' => $netSales - $cost, 'returns' => $returns->sum(fn ($r) => Money::toMinor($r->total_base))],
        ]);
    }

    private function filters(Request $request, Carbon $defaultFrom): array
    {
        $from = $request->query('from') ?: $defaultFrom->toDateString();
        $to = $request->query('to') ?: now()->toDateString();
        $allowed = $request->user()->allowedBranchIds();
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        if ($allowed !== null) {
            $branchId = in_array($branchId, $allowed, true) ? $branchId : $allowed[0];
        }

        return [$from, $to, $branchId ? [$branchId] : null, $branchId];
    }

    private function branches()
    {
        $ids = auth()->user()->allowedBranchIds();

        return Branch::when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get();
    }
}
