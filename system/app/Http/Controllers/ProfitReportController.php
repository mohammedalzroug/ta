<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ItemCategory;
use App\Models\SalesInvoice;
use App\Models\Warehouse;
use App\Services\Reports\SalesAnalysisService;
use App\Support\Period;
use Illuminate\Http\Request;

/** تقرير الأرباح (حسب الصنف أو القسم) وتقرير مبيعات الأصناف — بفترات جاهزة وفلاتر الأقسام والمستودعات */
class ProfitReportController extends Controller
{
    public function __construct(private SalesAnalysisService $analysis) {}

    /** الأرباح من الأصناف المباعة، أو مجمّعة حسب الأقسام، مع ربح الخدمات */
    public function profit(Request $request)
    {
        abort_unless($request->user()->can('inventory.costs'), 403, 'تقرير الأرباح يحتاج صلاحية رؤية التكلفة.');
        $f = $this->filters($request);
        $by = $request->query('by') === 'category' ? 'category' : 'item';
        $rows = $this->analysis->byItem($f);
        $sort = in_array($request->query('sort'), ['profit', 'net_value', 'net_qty', 'margin'], true) ? $request->query('sort') : 'profit';
        $list = $by === 'category' ? $this->analysis->byCategory($rows) : $rows;
        $list = $list->sortByDesc(fn ($r) => $sort === 'margin' ? ($r['net_value'] ? $r['profit'] / $r['net_value'] : -INF) : $r[$sort])->values();
        $services = $this->analysis->services($f);
        $totals = [
            'net_qty' => $rows->sum('net_qty'), 'net_value' => $rows->sum('net_value'), 'cost' => $rows->sum('cost'), 'profit' => $rows->sum('profit'),
            'ret_value' => $rows->sum('ret_value'), 'services' => array_sum(array_column($services, 'profit')),
        ];

        return view('reports.profit', $this->common($request, $f) + compact('list', 'by', 'sort', 'services', 'totals'));
    }

    /** مبيعات الأصناف: الكميات والقيم لكل صنف مع الرصيد الحالي */
    public function itemSales(Request $request)
    {
        $f = $this->filters($request);
        $rows = $this->analysis->byItem($f);
        $sort = in_array($request->query('sort'), ['net_qty', 'net_value', 'name'], true) ? $request->query('sort') : 'net_qty';
        $rows = $sort === 'name' ? $rows->sortBy(fn ($r) => $r['item']->name)->values() : $rows->sortByDesc($sort)->values();
        $stock = $this->analysis->stock($rows->pluck('item.id'), $f['warehouse_ids'] ?: $this->allowedWarehouses($request)->pluck('id')->all());
        $days = max(1, (int) \Illuminate\Support\Carbon::parse($f['from'])->diffInDays(\Illuminate\Support\Carbon::parse($f['to'])) + 1);
        $totals = ['sold_qty' => $rows->sum('sold_qty'), 'ret_qty' => $rows->sum('ret_qty'), 'net_qty' => $rows->sum('net_qty'), 'net_value' => $rows->sum('net_value'),
            'profit' => $rows->sum('profit'), 'cost' => $rows->sum('cost')];

        return view('reports.item-sales', $this->common($request, $f) + compact('rows', 'stock', 'days', 'totals', 'sort'));
    }

    private function filters(Request $request): array
    {
        [$from, $to, $preset] = Period::resolve($request);
        $allowed = $this->allowedWarehouses($request)->pluck('id')->all();
        $wh = array_values(array_intersect(array_map('intval', (array) $request->query('warehouse_ids', [])), $allowed));

        return [
            'from' => $from, 'to' => $to, 'preset' => $preset,
            'branch_ids' => $request->user()->allowedBranchIds() ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'warehouse_ids' => $wh,
            'category_id' => $request->integer('category_id') ?: null,
            'kind' => isset(SalesInvoice::KINDS[$request->query('kind')]) ? $request->query('kind') : null,
            'q' => trim((string) $request->query('q')) ?: null,
        ];
    }

    private function allowedWarehouses(Request $request)
    {
        return Warehouse::allowedFor($request->user())->with('branch')->orderBy('branch_id')->orderBy('id')->get();
    }

    private function common(Request $request, array $f): array
    {
        $ids = $request->user()->allowedBranchIds();

        return [
            'f' => $f, 'from' => $f['from'], 'to' => $f['to'], 'preset' => $f['preset'],
            'branches' => Branch::when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(),
            'warehouses' => $this->allowedWarehouses($request),
            'categories' => ItemCategory::orderBy('sort')->orderBy('name')->get(),
        ];
    }
}
