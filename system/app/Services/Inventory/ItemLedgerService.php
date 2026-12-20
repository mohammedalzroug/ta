<?php

namespace App\Services\Inventory;

use App\Models\Item;
use App\Models\StockMovement;
use App\Support\Money;

/**
 * دفتر أستاذ الأصناف: رصيد أول المدة، ثم الحركات بالترتيب الزمني
 * (أرصدة افتتاحية، مشتريات، مبيعات ولمن، نقل، جرد) مع رصيد جارٍ بالكمية والقيمة.
 */
class ItemLedgerService
{
    /**
     * @param  int[]  $warehouseIds  المستودعات المشمولة
     * @param  string  $method  average | fifo
     * @param  int|null  $lastN  لعرض آخر N حركة فقط (النافذة السريعة)، ويصبح ما قبلها رصيداً سابقاً
     */
    public function build(Item $item, array $warehouseIds, string $from, string $to, string $method = 'average', ?int $lastN = null): array
    {
        $col = $method === 'fifo' ? 'cost_fifo' : 'cost_avg';
        $base = fn () => StockMovement::query()->where('item_id', $item->id)->whereIn('warehouse_id', $warehouseIds);

        $opening = $base()->whereDate('movement_date', '<', $from)->selectRaw("COALESCE(SUM(qty),0) q, COALESCE(SUM({$col}),0) v")->first();
        $openQty = (int) $opening->q;
        $openValue = Money::toMinor($opening->v);

        $movements = $base()->with('warehouse:id,name')
            ->whereDate('movement_date', '>=', $from)->whereDate('movement_date', '<=', $to)
            ->orderBy('movement_date')->orderBy('id')->get();

        $truncated = false;
        if ($lastN !== null && $movements->count() > $lastN) {
            // ما قبل آخر N حركة يُضاف إلى الرصيد السابق
            foreach ($movements->slice(0, $movements->count() - $lastN) as $m) {
                $openQty += $m->qty;
                $openValue += Money::toMinor($m->{$col});
            }
            $movements = $movements->slice(-$lastN)->values();
            $truncated = true;
        }

        $qty = $openQty;
        $value = $openValue;
        $tot = ['in_qty' => 0, 'out_qty' => 0, 'in_value' => 0, 'out_value' => 0];
        $rows = [];
        foreach ($movements as $m) {
            $v = Money::toMinor($m->{$col});
            $qty += $m->qty;
            $value += $v;
            if ($m->qty === 0) {
                $tot[$v >= 0 ? 'in_value' : 'out_value'] += abs($v); // إعادة تقييم: قيمة بدون كمية
            } elseif ($m->qty > 0) {
                $tot['in_qty'] += $m->qty;
                $tot['in_value'] += $v;
            } else {
                $tot['out_qty'] += -$m->qty;
                $tot['out_value'] += -$v;
            }
            $rows[] = [
                'm' => $m,
                'in' => $m->qty > 0 ? $m->qty : null,
                'out' => $m->qty < 0 ? -$m->qty : null,
                'unit_cost' => $m->qty === 0 ? null : Money::fromMinor((int) round(abs($v) / max(1, abs($m->qty)))),
                'value' => Money::fromMinor($v),
                'balance_qty' => $qty,
                'balance_value' => Money::fromMinor($value),
            ];
        }

        return [
            'item' => $item,
            'from' => $from,
            'to' => $to,
            'method' => $method,
            'truncated' => $truncated,
            'opening_qty' => $openQty,
            'opening_value' => Money::fromMinor($openValue),
            'rows' => $rows,
            'in_qty' => $tot['in_qty'],
            'out_qty' => $tot['out_qty'],
            'in_value' => Money::fromMinor($tot['in_value']),
            'out_value' => Money::fromMinor($tot['out_value']),
            'closing_qty' => $qty,
            'closing_value' => Money::fromMinor($value),
            'has_prices' => $movements->contains(fn ($m) => $m->unit_price !== null),
        ];
    }
}
