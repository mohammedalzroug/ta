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

        // الملخصات بالتجميع في قاعدة البيانات، وقائمة الفواتير على صفحات (سنة كاملة = عشرات آلاف الفواتير)
        $base = fn () => $scope(SalesInvoice::query(), 'sales_invoices')
            ->whereBetween('invoice_date', [$from, $to])
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('seller_id'), fn ($q, $v) => $q->where('seller_id', $v));
        $invoices = $base()->with(['customer', 'seller', 'branch', 'payments'])->orderBy('invoice_date')->orderBy('id')->paginate(per_page(200))->withQueryString();
        $returns = $scope(SalesReturn::with(['customer', 'invoice']), 'sales_returns')->whereBetween('return_date', [$from, $to])
            ->when($request->query('kind'), fn ($q, $v) => $q->whereHas('invoice', fn ($w) => $w->where('kind', $v)))
            ->when($request->query('seller_id'), fn ($q, $v) => $q->whereHas('invoice', fn ($w) => $w->where('seller_id', $v)))
            ->orderBy('return_date')->get();

        $m = fn ($c, $f) => $c->sum(fn ($x) => Money::toMinor($x->{$f}));
        $agg = $base()->selectRaw("COUNT(*) n, COALESCE(SUM(total_base),0) sales, COALESCE(SUM(cost_total),0) cost,
            COALESCE(SUM(CASE WHEN currency_code = 'USD' THEN discount * fx_rate ELSE discount END),0) disc")->first();
        $sales = Money::toMinor(round((float) $agg->sales, 3));
        $ret = $m($returns, 'total_base');
        $cost = Money::toMinor(round((float) $agg->cost, 3)) - $m($returns, 'cost_total');
        $summary = [
            'count' => (int) $agg->n, 'sales' => $sales, 'discount' => Money::toMinor(round((float) $agg->disc, 3)),
            'returns' => $ret, 'net' => $sales - $ret, 'cost' => $cost, 'profit' => $sales - $ret - $cost,
        ];

        $names = User::pluck('name', 'id');
        $bySeller = $base()->selectRaw('seller_id, COUNT(*) n, SUM(total_base) t, SUM(cost_total) c')->groupBy('seller_id')->get()
            ->map(fn ($r) => ['name' => $names[$r->seller_id] ?? '—', 'count' => (int) $r->n,
                'total' => Money::toMinor(round((float) $r->t, 3)), 'profit' => Money::toMinor(round((float) $r->t - (float) $r->c, 3))])->sortByDesc('total');
        $ids = $base()->select('id');
        $byMethod = SalesPayment::whereIn('sales_invoice_id', $ids)->selectRaw('method, SUM(amount_base) t')->groupBy('method')->pluck('t', 'method')
            ->map(fn ($v) => Money::toMinor(round((float) $v, 3)));
        $itemRows = SalesInvoiceLine::whereIn('sales_invoice_id', $base()->select('id'))
            ->selectRaw('item_id, SUM(qty) q, SUM(line_base) t, SUM(cost_total) c')->groupBy('item_id')->orderByDesc('t')->limit(20)->get();
        $items = \App\Models\Item::whereIn('id', $itemRows->pluck('item_id'))->get()->keyBy('id');
        $byItem = $itemRows->filter(fn ($r) => isset($items[$r->item_id]))->map(fn ($r) => ['item' => $items[$r->item_id], 'qty' => (int) $r->q,
            'total' => Money::toMinor(round((float) $r->t, 3)), 'profit' => Money::toMinor(round((float) $r->t - (float) $r->c, 3))]);

        return view('sales.reports.sales', [
            'invoices' => $invoices, 'returns' => $returns, 'summary' => $summary, 'bySeller' => $bySeller, 'byMethod' => $byMethod, 'byItem' => $byItem,
            'from' => $from, 'to' => $to, 'branches' => Branch::when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(),
            'sellers' => User::whereIn('id', SalesInvoice::query()->distinct()->pluck('seller_id'))->orderBy('name')->get(),
        ]);
    }
}
