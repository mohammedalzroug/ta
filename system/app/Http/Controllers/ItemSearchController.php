<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Http\Request;

/** بحث الأصناف لشاشات المستندات: بالاسم أو الكود أو الباركود، مع الرصيد في المستودع المختار */
class ItemSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAny(['inventory.view', 'sales.pos', 'sales.wholesale', 'sales.return', 'purchases.local', 'purchases.import', 'purchases.return', 'purchases.request']), 403);
        $wh = $request->query('warehouse_id') ? Warehouse::allowedFor($user)->find($request->query('warehouse_id')) : null;
        $q = Item::query()->where('is_active', true);

        if ($ids = $request->query('ids')) {
            $q->whereIn('id', array_filter(array_map('intval', explode(',', $ids))));
        } elseif ($cat = $request->query('category_id')) {
            $q->where('category_id', $cat);
        } else {
            $term = trim((string) $request->query('q'));
            if ($term === '') {
                return response()->json([]);
            }
            // تطابق تام للباركود أو الكود أولاً (قارئ الباركود)
            $exact = (clone $q)->where(fn ($w) => $w->where('barcode', $term)->orWhere('code', $term)
                ->orWhereIn('id', \App\Models\ItemBarcode::select('item_id')->where('barcode', $term)))->first();
            if ($exact) {
                $q->whereKey($exact->id);
            } else {
                $q->search($term);
            }
        }
        $items = $q->orderBy('name')->limit($request->query('category_id') || $request->query('ids') ? 500 : 20)->get();

        $balances = $wh ? StockBalance::where('warehouse_id', $wh->id)->whereIn('item_id', $items->pluck('id'))->get()->keyBy('item_id') : collect();
        $showCost = $user->can('inventory.costs');
        // طلبات الشراء: الرصيد الكلي في كل المستودعات المسموحة
        $totals = $request->boolean('total_stock') ? StockBalance::whereIn('item_id', $items->pluck('id'))
            ->when($user->allowedBranchIds(), fn ($q, $ids) => $q->whereIn('warehouse_id', Warehouse::whereIn('branch_id', $ids)->select('id')))
            ->groupBy('item_id')->selectRaw('item_id, SUM(qty) q')->pluck('q', 'item_id') : collect();

        return response()->json($items->map(function (Item $i) use ($balances, $showCost, $totals) {
            $b = $balances->get($i->id);
            $qty = $b?->qty ?? 0;

            return [
                'id' => $i->id,
                'code' => $i->code,
                'name' => $i->name,
                'barcode' => $i->barcode,
                'unit' => $i->unit,
                'track_imei' => $i->track_imei,
                'warranty' => $i->warrantyLabel(),
                'image' => $i->imageUrl(),
                'qty' => $qty,
                'unit_cost' => $showCost ? ($qty > 0 ? Money::fromMinor((int) round(Money::toMinor($b->avg_value) / $qty)) : ($i->last_cost ?? '0.000')) : null,
                'sale_price' => $i->sale_price,
                'wholesale_price' => $i->wholesale_price,
                'last_cost' => $showCost ? $i->last_cost : null,
                'stock_total' => (int) ($totals[$i->id] ?? 0),
            ];
        })->values());
    }
}
