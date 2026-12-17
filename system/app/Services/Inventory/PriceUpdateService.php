<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\PurchaseInvoiceLine;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تحديث أسعار البيع عند تغير سعر الدولار: السعر الجديد = السعر الحالي × السعر الجديد ÷ سعر الدولار الذي بُني عليه.
 * التكلفة لا تتغير (تكلفة تاريخية بسعر يوم الشراء)؛ الذي يتغير سعر البيع فقط.
 * مخصص للهواتف الجديدة والمستوردة؛ الشواحن والكفرات والكماليات تُستبعد باختيار الأقسام.
 */
class PriceUpdateService
{
    /** @return Collection<int, array{item:Item, base_rate:float, sale:string, new_sale:string, wholesale:?string, new_wholesale:?string}> */
    public function preview(array $categoryIds, bool $importedOnly, string $newRate, ?string $fallbackRate, ?float $step = null): Collection
    {
        if ((float) $newRate <= 0) {
            throw new AccountingException('أدخل سعر الدولار الجديد.');
        }
        $step ??= (float) (Setting::get('price_round') ?: 0);
        $q = Item::with('category')->where('is_active', true)->where('sale_price', '>', 0);
        if ($categoryIds) {
            $q->whereIn('category_id', $categoryIds);
        }
        if ($importedOnly) {
            $q->whereIn('id', PurchaseInvoiceLine::query()->join('purchase_invoices as p', 'p.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
                ->where('p.kind', 'import')->select('purchase_invoice_lines.item_id'));
        }

        return $q->orderBy('category_id')->orderBy('name')->get()->map(function (Item $i) use ($newRate, $fallbackRate, $step) {
            $base = (float) ($i->price_rate ?: $fallbackRate);
            if ($base <= 0) {
                return null;
            }
            $factor = (float) $newRate / $base;
            $calc = fn ($p) => $p === null || (float) $p <= 0 ? null : number_format($this->round((float) $p * $factor, $step), 3, '.', '');

            return ['item' => $i, 'base_rate' => $base, 'sale' => $i->sale_price, 'new_sale' => $calc($i->sale_price),
                'wholesale' => $i->wholesale_price, 'new_wholesale' => $calc($i->wholesale_price)];
        })->filter()->values();
    }

    /** يطبق التحديث على الأصناف المختارة فقط */
    public function apply(array $itemIds, array $categoryIds, bool $importedOnly, string $newRate, ?string $fallbackRate, ?float $step = null): int
    {
        $rows = $this->preview($categoryIds, $importedOnly, $newRate, $fallbackRate, $step)->whereIn('item.id', array_map('intval', $itemIds));
        DB::transaction(function () use ($rows, $newRate) {
            foreach ($rows as $r) {
                $r['item']->update(['sale_price' => $r['new_sale'], 'wholesale_price' => $r['new_wholesale'] ?? $r['item']->wholesale_price, 'price_rate' => $newRate]);
            }
        });
        AuditLog::record('prices.update', 'تحديث أسعار '.$rows->count().' صنف بسعر الدولار '.$newRate, null,
            ['rate' => $newRate, 'items' => $rows->map(fn ($r) => [$r['item']->code, $r['sale'], $r['new_sale']])->values()->all()]);

        return $rows->count();
    }

    private function round(float $v, float $step): float
    {
        return $step > 0 ? round($v / $step) * $step : round($v, 3);
    }
}
