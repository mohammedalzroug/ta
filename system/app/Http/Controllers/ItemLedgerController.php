<?php

namespace App\Http\Controllers;

use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\Inventory\ItemLedgerService;
use Illuminate\Http\Request;

/** حركة الصنف (دفتر أستاذ الصنف) */
class ItemLedgerController extends Controller
{
    public function __invoke(Request $request, ItemLedgerService $service)
    {
        $warehouses = Warehouse::allowedFor($request->user())->with('branch')->orderBy('branch_id')->get();
        $item = $request->query('item_id') ? Item::find($request->query('item_id')) : null;
        $f = self::filters($request, $warehouses);

        return view('inventory.item-ledger', [
            'item' => $item,
            'warehouses' => $warehouses,
            'f' => $f,
            'ledger' => $item ? $service->build($item, $f['warehouse_ids'], $f['from'], $f['to'], $f['method']) : null,
        ]);
    }

    /** فلاتر مشتركة مع كرت الصنف */
    public static function filters(Request $request, $warehouses): array
    {
        $official = FiscalYear::current()?->valuation_method ?? 'average';
        // النطاق: كل ما يسمح به المستخدم، أو فرع (b5)، أو مستودع (w7) — ضمن صلاحياته فقط
        $scope = (string) $request->query('scope', $request->query('warehouse_id') ? 'w'.$request->query('warehouse_id') : '');
        $ids = $warehouses->pluck('id')->all();
        if (preg_match('/^([bw])(\d+)$/', $scope, $mm)) {
            $sel = $mm[1] === 'w' ? $warehouses->where('id', (int) $mm[2]) : $warehouses->where('branch_id', (int) $mm[2]);
            $sel->isNotEmpty() ? $ids = $sel->pluck('id')->all() : $scope = '';
        } else {
            $scope = '';
        }

        return [
            'from' => $request->query('from') ?: (FiscalYear::current()?->start_date?->toDateString() ?? now()->startOfYear()->toDateString()),
            'to' => $request->query('to') ?: now()->toDateString(),
            'scope' => $scope,
            'warehouse_ids' => $ids,
            'single' => count($ids) === 1,
            'method' => in_array($request->query('method'), ['average', 'fifo'], true) ? $request->query('method') : $official,
            'official' => $official,
        ];
    }
}
