<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Branch;
use App\Models\FiscalYear;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Accounting\LedgerService;
use App\Support\Money;
use Illuminate\Http\Request;

class StockReportController extends Controller
{
    public function __invoke(Request $request, LedgerService $ledger)
    {
        $user = $request->user();
        $warehouses = Warehouse::allowedFor($user)->with('branch')->orderBy('branch_id')->get();
        $whId = $request->query('warehouse_id');
        $scope = $whId ? $warehouses->where('id', (int) $whId) : $warehouses;
        $official = FiscalYear::current()?->valuation_method ?? 'average';
        $method = in_array($request->query('method'), ['average', 'fifo'], true) ? $request->query('method') : $official;
        $col = $method === 'fifo' ? 'fifo_value' : 'avg_value';
        $showCost = $user->can('inventory.costs');

        $balances = StockBalance::with('item.category')
            ->whereIn('warehouse_id', $scope->pluck('id'))
            ->whereHas('item', fn ($q) => $q->when($request->query('category_id'), fn ($w, $v) => $w->where('category_id', $v))
                ->search($request->query('q')))
            ->get();

        // تجميع حسب الصنف (عند اختيار كل المستودعات) ثم حسب القسم
        $rows = $balances->groupBy('item_id')->map(function ($group) use ($col) {
            $item = $group->first()->item;
            $qty = $group->sum('qty');
            $value = $group->sum(fn ($b) => Money::toMinor($b->{$col}));

            return ['item' => $item, 'qty' => $qty, 'value' => $value, 'unit' => $qty > 0 ? (int) round($value / $qty) : 0, 'low' => $item->min_qty > 0 && $qty <= $item->min_qty];
        });
        if ($request->query('filter') === 'low') {
            $rows = $rows->where('low', true);
        } elseif ($request->query('filter') !== 'all') {
            $rows = $rows->filter(fn ($r) => $r['qty'] != 0 || $r['value'] != 0);
        }
        $byCategory = $rows->sortBy(fn ($r) => $r['item']->name)->groupBy(fn ($r) => $r['item']->category->name)->sortKeys();

        // مطابقة قيمة المخزون مع حساب المخزون في الأستاذ العام (بالسياسة المعتمدة)
        $reconcile = [];
        if ($showCost && ! $request->query('category_id') && ! $request->query('q')) {
            foreach ($scope->groupBy('branch_id') as $branchId => $whs) {
                $allBranchWh = $warehouses->where('branch_id', $branchId);
                if ($whId && $allBranchWh->count() > 1) {
                    continue; // المطابقة على مستوى الفرع كاملاً
                }
                $stock = StockBalance::whereIn('warehouse_id', $allBranchWh->pluck('id'))->get()
                    ->sum(fn ($b) => Money::toMinor($official === 'fifo' ? $b->fifo_value : $b->avg_value));
                $acc = Account::where('system_key', "inventory.branch.{$branchId}")->first();
                $gl = $acc ? Money::toMinor($ledger->balance($acc)) : 0;
                $reconcile[] = ['branch' => Branch::find($branchId), 'stock' => $stock, 'gl' => $gl];
            }
        }

        return view('inventory.report', [
            'warehouses' => $warehouses,
            'categories' => ItemCategory::orderBy('sort')->get(),
            'byCategory' => $byCategory,
            'totalValue' => $rows->sum('value'),
            'totalQty' => $rows->sum('qty'),
            'method' => $method,
            'official' => $official,
            'showCost' => $showCost,
            'reconcile' => $reconcile,
        ]);
    }
}
