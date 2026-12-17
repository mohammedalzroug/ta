<?php

namespace App\Http\Controllers;

use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\Warehouse;
use App\Services\Inventory\ItemLedgerService;
use Illuminate\Http\Request;

/** تقرير دفتر أستاذ الأصناف */
class ItemLedgerController extends Controller
{
    public function __invoke(Request $request, ItemLedgerService $service)
    {
        $warehouses = Warehouse::allowedFor($request->user())->orderBy('branch_id')->get();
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
        $whId = (int) $request->query('warehouse_id');
        $ids = $whId && $warehouses->contains('id', $whId) ? [$whId] : $warehouses->pluck('id')->all();

        return [
            'from' => $request->query('from') ?: (FiscalYear::current()?->start_date?->toDateString() ?? now()->startOfYear()->toDateString()),
            'to' => $request->query('to') ?: now()->toDateString(),
            'warehouse_id' => $whId ?: null,
            'warehouse_ids' => $ids,
            'method' => in_array($request->query('method'), ['average', 'fifo'], true) ? $request->query('method') : $official,
            'official' => $official,
        ];
    }
}
