<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesPayment;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\Accounting\PartyAging;
use App\Services\Sales\CustomerService;
use App\Support\Money;
use Illuminate\Http\Request;

class SalesReportController extends Controller
{
    /** أعمار ديون العملاء 30-60-90 */
    public function aging(Request $request, CustomerService $service)
    {
        $asOf = $request->query('as_of') ?: now()->toDateString();
        $rows = [];
        $totals = [];
        foreach (Customer::orderBy('currency_code')->orderBy('name')->get() as $c) {
            $a = $service->aging($c, $asOf);
            if (Money::isZero($a['total']) && Money::isZero($a['advance'])) {
                continue;
            }
            $rows[] = ['party' => $c, 'aging' => $a];
            foreach (array_merge(array_keys(PartyAging::BUCKETS), ['total', 'overdue']) as $k) {
                $v = $k === 'total' || $k === 'overdue' ? $a[$k] : $a['buckets'][$k];
                $totals[$c->currency_code][$k] = ($totals[$c->currency_code][$k] ?? 0) + Money::toMinor($v);
            }
        }

        return view('sales.reports.aging', compact('rows', 'totals', 'asOf'));
    }

    /** تقرير المبيعات: الإجمالي، المرتجعات، الصافي، التكلفة والربح، حسب البائع وطريقة الدفع والصنف */
    public function sales(Request $request)
    {
        $user = $request->user();
        $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();
        $ids = $user->allowedBranchIds();
        $branch = $request->query('branch_id');
        $scope = fn ($q, string $table) => $q->when($ids, fn ($w) => $w->whereIn("{$table}.branch_id", $ids))
            ->when($branch, fn ($w) => $w->where("{$table}.branch_id", $branch));

        $invoices = $scope(SalesInvoice::with(['customer', 'seller', 'branch', 'payments']), 'sales_invoices')
            ->whereBetween('invoice_date', [$from, $to])
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('seller_id'), fn ($q, $v) => $q->where('seller_id', $v))
            ->orderBy('invoice_date')->orderBy('id')->get();
        $returns = $scope(SalesReturn::with(['customer', 'invoice']), 'sales_returns')->whereBetween('return_date', [$from, $to])
            ->when($request->query('kind'), fn ($q, $v) => $q->whereHas('invoice', fn ($w) => $w->where('kind', $v)))
            ->when($request->query('seller_id'), fn ($q, $v) => $q->whereHas('invoice', fn ($w) => $w->where('seller_id', $v)))
            ->orderBy('return_date')->get();

        $m = fn ($c, $f) => $c->sum(fn ($x) => Money::toMinor($x->{$f}));
        $sales = $m($invoices, 'total_base');
        $ret = $m($returns, 'total_base');
        $cost = $m($invoices, 'cost_total') - $m($returns, 'cost_total');
        $summary = [
            'count' => $invoices->count(), 'sales' => $sales, 'discount' => $invoices->sum(fn ($i) => Money::toMinor($i->isUsd() ? Money::multiply($i->discount, $i->fx_rate) : $i->discount)),
            'returns' => $ret, 'net' => $sales - $ret, 'cost' => $cost, 'profit' => $sales - $ret - $cost,
        ];

        $bySeller = $invoices->groupBy('seller_id')->map(fn ($g) => ['name' => $g->first()->seller?->name ?? '—', 'count' => $g->count(),
            'total' => $m($g, 'total_base'), 'profit' => $m($g, 'total_base') - $m($g, 'cost_total')])->sortByDesc('total');
        $byMethod = SalesPayment::whereIn('sales_invoice_id', $invoices->pluck('id'))->get()->groupBy('method')
            ->map(fn ($g) => $g->sum(fn ($p) => Money::toMinor($p->amount_base)));
        $byItem = SalesInvoiceLine::with('item')->whereIn('sales_invoice_id', $invoices->pluck('id'))->get()->groupBy('item_id')
            ->map(fn ($g) => ['item' => $g->first()->item, 'qty' => $g->sum('qty'), 'total' => $m($g, 'line_base'), 'profit' => $m($g, 'line_base') - $m($g, 'cost_total')])
            ->sortByDesc('total')->take(20);

        return view('sales.reports.sales', [
            'invoices' => $invoices, 'returns' => $returns, 'summary' => $summary, 'bySeller' => $bySeller, 'byMethod' => $byMethod, 'byItem' => $byItem,
            'from' => $from, 'to' => $to, 'branches' => Branch::when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(),
            'sellers' => User::whereIn('id', SalesInvoice::query()->distinct()->pluck('seller_id'))->orderBy('name')->get(),
        ]);
    }
}
