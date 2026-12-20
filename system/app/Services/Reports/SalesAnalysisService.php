<?php

namespace App\Services\Reports;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\SalesInvoiceLine;
use App\Models\SalesInvoiceService;
use App\Models\SalesReturnLine;
use App\Models\StockBalance;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * تحليل مبيعات الأصناف وأرباحها لفترة: المبيعات − المرتجعات، بالتكلفة الفعلية المسجلة في كل سطر.
 * القيم بالدينار (فواتير الدولار بما يقابلها بسعر صرف الفاتورة)، والسعر صافٍ بعد خصم الفاتورة.
 *
 * @phpstan-type Filters array{from:string,to:string,branch_ids:?array,branch_id:?int,warehouse_ids:array,category_id:?int,kind:?string,q:?string}
 */
class SalesAnalysisService
{
    /** صف لكل صنف: الكمية المباعة والمرتجعة والصافي والقيمة والتكلفة والربح (بالقرش) */
    public function byItem(array $f): Collection
    {
        $scope = function ($q, string $t, string $dateCol) use ($f) {
            return $q->whereDateBetween("{$t}.{$dateCol}", $f['from'], $f['to'])
                ->when($f['branch_ids'], fn ($w, $ids) => $w->whereIn("{$t}.branch_id", $ids))
                ->when($f['branch_id'], fn ($w, $id) => $w->where("{$t}.branch_id", $id))
                ->when($f['warehouse_ids'], fn ($w, $ids) => $w->whereIn("{$t}.warehouse_id", $ids));
        };
        $itemFilter = fn ($q, string $col) => $q
            ->when($f['category_id'], fn ($w, $c) => $w->whereIn($col, Item::where('category_id', $c)->select('id')))
            ->when($f['q'] ?? null, fn ($w, $s) => $w->whereIn($col, Item::where(fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', $s)->orWhere('barcode', $s))->select('id')));

        $sales = $itemFilter($scope(SalesInvoiceLine::join('sales_invoices as i', 'i.id', '=', 'sales_invoice_lines.sales_invoice_id'), 'i', 'invoice_date')
            ->when($f['kind'], fn ($w, $k) => $w->where('i.kind', $k)), 'sales_invoice_lines.item_id')
            ->selectRaw('sales_invoice_lines.item_id, SUM(sales_invoice_lines.qty) q, SUM(sales_invoice_lines.line_base) v, SUM(sales_invoice_lines.cost_total) c, COUNT(DISTINCT i.id) n')
            ->groupBy('sales_invoice_lines.item_id')->get()->keyBy('item_id');
        $returns = $itemFilter($scope(SalesReturnLine::join('sales_returns as r', 'r.id', '=', 'sales_return_lines.sales_return_id'), 'r', 'return_date')
            ->when($f['kind'], fn ($w, $k) => $w->whereIn('r.sales_invoice_id', \App\Models\SalesInvoice::where('kind', $k)->select('id'))), 'sales_return_lines.item_id')
            ->selectRaw('sales_return_lines.item_id, SUM(sales_return_lines.qty) q, SUM(sales_return_lines.line_base) v, SUM(sales_return_lines.cost) c')
            ->groupBy('sales_return_lines.item_id')->get()->keyBy('item_id');

        $ids = $sales->keys()->merge($returns->keys())->unique();
        $items = Item::with('category')->whereIn('id', $ids)->get()->keyBy('id');
        $m = fn ($v) => Money::toMinor(round((float) $v, 3));

        return $ids->filter(fn ($id) => isset($items[$id]))->map(function ($id) use ($sales, $returns, $items, $m) {
            $s = $sales[$id] ?? null;
            $r = $returns[$id] ?? null;
            $row = [
                'item' => $items[$id], 'invoices' => (int) ($s->n ?? 0),
                'sold_qty' => (int) ($s->q ?? 0), 'sold_value' => $m($s->v ?? 0), 'sold_cost' => $m($s->c ?? 0),
                'ret_qty' => (int) ($r->q ?? 0), 'ret_value' => $m($r->v ?? 0), 'ret_cost' => $m($r->c ?? 0),
            ];
            $row['net_qty'] = $row['sold_qty'] - $row['ret_qty'];
            $row['net_value'] = $row['sold_value'] - $row['ret_value'];
            $row['cost'] = $row['sold_cost'] - $row['ret_cost'];
            $row['profit'] = $row['net_value'] - $row['cost'];

            return $row;
        })->values();
    }

    /** تجميع صفوف الأصناف حسب القسم */
    public function byCategory(Collection $rows): Collection
    {
        $cats = ItemCategory::pluck('name', 'id');
        $sum = ['sold_qty', 'sold_value', 'ret_qty', 'ret_value', 'net_qty', 'net_value', 'cost', 'profit'];

        return $rows->groupBy(fn ($r) => $r['item']->category_id)->map(function ($g, $cid) use ($cats, $sum) {
            $row = ['category_id' => $cid, 'name' => $cats[$cid] ?? '—', 'items' => $g->count()];
            foreach ($sum as $k) {
                $row[$k] = $g->sum($k);
            }

            return $row;
        })->values();
    }

    /** ربح الخدمات (تركيب، صيانة، برمجة) في الفترة: صافي الإيراد − نصيب الفنيين */
    public function services(array $f): array
    {
        $rows = SalesInvoiceService::join('sales_invoices as i', 'i.id', '=', 'sales_invoice_services.sales_invoice_id')
            ->whereDateBetween('i.invoice_date', $f['from'], $f['to'])
            ->when($f['branch_ids'], fn ($w, $ids) => $w->whereIn('i.branch_id', $ids))
            ->when($f['branch_id'], fn ($w, $id) => $w->where('i.branch_id', $id))
            ->when($f['warehouse_ids'], fn ($w, $ids) => $w->whereIn('i.warehouse_id', $ids))
            ->when($f['kind'], fn ($w, $k) => $w->where('i.kind', $k))
            ->selectRaw("service_type, COUNT(*) n, SUM(CASE WHEN i.currency_code = 'USD' THEN net_total * i.fx_rate ELSE net_total END) v, SUM(share_amount) s")
            ->groupBy('service_type')->get();
        $m = fn ($v) => Money::toMinor(round((float) $v, 3));

        return $rows->map(fn ($r) => ['type' => $r->service_type, 'label' => SalesInvoiceService::TYPES[$r->service_type][0] ?? $r->service_type,
            'count' => (int) $r->n, 'revenue' => $m($r->v), 'share' => $m($r->s), 'profit' => $m($r->v) - $m($r->s)])->values()->all();
    }

    /** الرصيد الحالي للأصناف في المستودعات المختارة (أو كل المسموح بها) */
    public function stock(Collection $itemIds, array $warehouseIds): array
    {
        return StockBalance::whereIn('item_id', $itemIds)->when($warehouseIds, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->selectRaw('item_id, SUM(qty) q')->groupBy('item_id')->pluck('q', 'item_id')->map(fn ($v) => (int) $v)->all();
    }
}
