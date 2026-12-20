<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Services\Purchasing\SupplierService;
use App\Support\Money;
use Illuminate\Http\Request;

class PurchaseReportController extends Controller
{
    /** أعمار ديون الموردين 30-60-90 */
    public function aging(Request $request, SupplierService $service)
    {
        $asOf = $request->query('as_of') ?: now()->toDateString();
        $rows = [];
        $totals = [];
        foreach (Supplier::orderBy('currency_code')->orderBy('name')->get() as $s) {
            $a = $service->aging($s, $asOf);
            if (Money::isZero($a['total']) && Money::isZero($a['advance'])) {
                continue;
            }
            $rows[] = ['supplier' => $s, 'aging' => $a];
            foreach (array_merge(array_keys(SupplierService::AGING), ['total', 'overdue']) as $k) {
                $v = $k === 'total' || $k === 'overdue' ? $a[$k] : $a['buckets'][$k];
                $totals[$s->currency_code][$k] = ($totals[$s->currency_code][$k] ?? 0) + Money::toMinor($v);
            }
        }

        return view('purchasing.reports.aging', compact('rows', 'totals', 'asOf'));
    }

    /** تقرير المشتريات: حسب الفترة والنوع والمورد، مع التجميع لكل مورد */
    public function purchases(Request $request)
    {
        $from = $request->query('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();
        $invoices = PurchaseInvoice::with(['supplier', 'branch'])->allowedFor($request->user())
            ->whereDateBetween('invoice_date', $from, $to)->where('status', '!=', 'cancelled')
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->orderBy('invoice_date')->orderBy('id')->get();
        $returns = PurchaseReturn::with(['supplier', 'invoice'])->allowedFor($request->user())
            ->whereDateBetween('return_date', $from, $to)
            ->when($request->query('kind'), fn ($q, $v) => $q->whereHas('invoice', fn ($w) => $w->where('kind', $v)))
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->orderBy('return_date')->orderBy('id')->get();
        $retBy = $returns->groupBy(fn ($r) => $r->partyName())->map(fn ($g) => $g->sum(fn ($r) => Money::toMinor($r->total_base)));
        $bySupplier = $invoices->groupBy(fn ($i) => $i->partyName())->map(fn ($g, $name) => [
            'count' => $g->count(),
            'subtotal_base' => Money::fromMinor($g->sum(fn ($i) => Money::toMinor($i->subtotal_base))),
            'costs_base' => Money::fromMinor($g->sum(fn ($i) => Money::toMinor($i->costs_base))),
            'usd' => Money::fromMinor($g->where('currency_code', 'USD')->sum(fn ($i) => Money::toMinor($i->subtotal))),
            'returns' => Money::fromMinor($retBy[$name] ?? 0),
        ])->sortByDesc(fn ($r) => Money::toMinor($r['subtotal_base']));

        return view('purchasing.reports.purchases', [
            'invoices' => $invoices, 'bySupplier' => $bySupplier, 'returns' => $returns, 'from' => $from, 'to' => $to,
            'suppliers' => Supplier::orderBy('name')->get(),
        ]);
    }
}
