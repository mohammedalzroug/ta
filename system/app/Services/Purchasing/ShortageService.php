<?php

namespace App\Services\Purchasing;

use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * نواقص المحل: الأصناف التي شارفت على النفاد حسب سرعة البيع.
 *  متوسط البيع اليومي = صافي المبيعات (مبيعات − مرتجعات) خلال الفترة ÷ عدد أيامها
 *  الأيام المتبقية = الرصيد ÷ متوسط البيع اليومي
 *  الكمية المقترحة = ما يكفي «أيام التغطية» المطلوبة − الرصيد (ولا تقل عن الحد الأدنى للصنف)
 */
class ShortageService
{
    /**
     * @param  list<int>|null  $warehouseIds  null = كل المستودعات
     * @return Collection<int, array{item:Item, qty:int, sold:int, daily:float, days_left:?float, suggested:int, reason:string, last_supplier:?string, last_date:?string}>
     */
    public function list(?array $warehouseIds, int $days = 30, int $cover = 30, ?int $categoryId = null, bool $all = false): Collection
    {
        $days = max(1, min(365, $days));
        $cover = max(1, min(365, $cover));
        $from = now()->subDays($days - 1)->toDateString();

        $stock = StockBalance::query()->when($warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->groupBy('item_id')->selectRaw('item_id, SUM(qty) q')->pluck('q', 'item_id');
        $sold = StockMovement::query()->when($warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->whereIn('type', ['sale', 'sales_return'])->whereDate('movement_date', '>=', $from)
            ->groupBy('item_id')->selectRaw('item_id, -SUM(qty) q')->pluck('q', 'item_id');
        // آخر مورد وتاريخ آخر شراء لكل صنف
        $last = DB::table('purchase_invoice_lines as l')->join('purchase_invoices as p', 'p.id', '=', 'l.purchase_invoice_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->whereIn('l.id', DB::table('purchase_invoice_lines')->selectRaw('MAX(id)')->groupBy('item_id'))
            ->get(['l.item_id', 's.name', 'p.invoice_date'])->keyBy('item_id');

        return Item::with('category')->where('is_active', true)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('category_id')->orderBy('name')->get()
            ->map(function (Item $i) use ($stock, $sold, $days, $cover, $last, $all) {
                $qty = (int) ($stock[$i->id] ?? 0);
                $s = max(0, (int) ($sold[$i->id] ?? 0));
                $daily = $s / $days;
                $daysLeft = $daily > 0 ? $qty / $daily : null;
                $need = max((int) ceil($daily * $cover) - $qty, (int) $i->min_qty - $qty, 0);
                $reason = match (true) {
                    $qty <= 0 && $s > 0 => 'نفد وعليه طلب',
                    $i->min_qty > 0 && $qty <= $i->min_qty => 'تحت الحد الأدنى',
                    $daysLeft !== null && $daysLeft <= $cover => 'ينفد قريباً',
                    default => '',
                };
                if (! $all && $reason === '') {
                    return null;
                }

                return ['item' => $i, 'qty' => $qty, 'sold' => $s, 'daily' => $daily, 'days_left' => $daysLeft, 'suggested' => $need,
                    'reason' => $reason, 'last_supplier' => $last[$i->id]->name ?? null, 'last_date' => $last[$i->id]->invoice_date ?? null];
            })->filter()
            ->sortBy(fn ($r) => [$r['qty'] > 0 ? 1 : 0, $r['days_left'] ?? 9999])->values();
    }
}
