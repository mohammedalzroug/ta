<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockLayer;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\Money;

/**
 * محرك تكلفة المخزون.
 * يحتفظ بتكلفتين متوازيتين لكل حركة: المتوسط المرجّح و FIFO.
 * القيود المحاسبية تستخدم سياسة السنة المالية، والأخرى للمقارنة في التقارير.
 * كل المبالغ هنا بالوحدات الصغرى (درهم) كأعداد صحيحة.
 */
class InventoryService
{
    /**
     * صرف كمية من المستودع
     *
     * @return array{avg:int, fifo:int, chunks: list<array{0:int,1:int}>}
     */
    public function issue(Item $item, Warehouse $wh, int $qty, string $date, string $type, string $sourceType, int $sourceId, array $meta = []): array
    {
        if ($qty <= 0) {
            throw new AccountingException("الكمية المصروفة للصنف {$item->name} يجب أن تكون أكبر من صفر.");
        }
        $balance = $this->lockBalance($item, $wh);
        if ($balance->qty < $qty) {
            throw new AccountingException("رصيد الصنف «{$item->name}» في {$wh->name} هو {$balance->qty} فقط، لا يكفي لصرف {$qty}.");
        }

        $avgValue = Money::toMinor($balance->avg_value);
        $avg = $qty === $balance->qty ? $avgValue : $this->share($avgValue, $qty, $balance->qty);

        $fifo = 0;
        $chunks = [];
        $need = $qty;
        $layers = StockLayer::where('item_id', $item->id)->where('warehouse_id', $wh->id)
            ->where('qty_remaining', '>', 0)->orderBy('id')->lockForUpdate()->get();
        foreach ($layers as $layer) {
            if ($need === 0) {
                break;
            }
            $take = min($need, $layer->qty_remaining);
            $remainingValue = Money::toMinor($layer->remaining_value);
            $value = $take === $layer->qty_remaining ? $remainingValue : $this->share($remainingValue, $take, $layer->qty_remaining);
            $layer->qty_remaining -= $take;
            $layer->remaining_value = Money::fromMinor($remainingValue - $value);
            $layer->save();
            $chunks[] = [$take, $value];
            $fifo += $value;
            $need -= $take;
        }
        if ($need > 0) {
            throw new AccountingException("طبقات FIFO للصنف {$item->name} غير مكتملة (فرق {$need}).");
        }

        $balance->qty -= $qty;
        $balance->avg_value = Money::fromMinor($avgValue - $avg);
        $balance->fifo_value = Money::fromMinor(Money::toMinor($balance->fifo_value) - $fifo);
        $balance->save();

        StockMovement::create([
            'item_id' => $item->id, 'warehouse_id' => $wh->id, 'movement_date' => $date, 'type' => $type,
            'qty' => -$qty, 'cost_avg' => Money::fromMinor(-$avg), 'cost_fifo' => Money::fromMinor(-$fifo),
            'qty_after' => $balance->qty, 'source_type' => $sourceType, 'source_id' => $sourceId, 'created_by' => auth()->id(),
        ] + $this->meta($meta));

        return ['avg' => $avg, 'fifo' => $fifo, 'chunks' => $chunks];
    }

    /**
     * إدخال كمية إلى المستودع.
     * $avgValue: القيمة الداخلة بطريقة المتوسط، $chunks: طبقات FIFO [كمية، قيمة] (افتراضياً طبقة واحدة بنفس القيمة)
     */
    public function receive(Item $item, Warehouse $wh, int $qty, string $date, string $type, string $sourceType, int $sourceId, int $avgValue, ?array $chunks = null, array $meta = []): StockMovement
    {
        if ($qty <= 0) {
            throw new AccountingException("الكمية الواردة للصنف {$item->name} يجب أن تكون أكبر من صفر.");
        }
        if ($avgValue < 0) {
            throw new AccountingException("تكلفة الصنف {$item->name} لا يمكن أن تكون سالبة.");
        }
        $chunks ??= [[$qty, $avgValue]];
        $fifo = array_sum(array_column($chunks, 1));

        $balance = $this->lockBalance($item, $wh);
        $balance->qty += $qty;
        $balance->avg_value = Money::fromMinor(Money::toMinor($balance->avg_value) + $avgValue);
        $balance->fifo_value = Money::fromMinor(Money::toMinor($balance->fifo_value) + $fifo);
        $balance->save();

        $movement = StockMovement::create([
            'item_id' => $item->id, 'warehouse_id' => $wh->id, 'movement_date' => $date, 'type' => $type,
            'qty' => $qty, 'cost_avg' => Money::fromMinor($avgValue), 'cost_fifo' => Money::fromMinor($fifo),
            'qty_after' => $balance->qty, 'source_type' => $sourceType, 'source_id' => $sourceId, 'created_by' => auth()->id(),
        ] + $this->meta($meta));
        foreach ($chunks as [$q, $v]) {
            StockLayer::create([
                'item_id' => $item->id, 'warehouse_id' => $wh->id, 'movement_id' => $movement->id,
                'layer_date' => $date, 'qty_in' => $q, 'qty_remaining' => $q, 'remaining_value' => Money::fromMinor($v),
            ]);
        }

        return $movement;
    }

    /**
     * إعادة تقييم تكلفة الرصيد الموجود بنسبة (تغير سعر الدولار): الكمية لا تتغير، القيمة × النسبة.
     * تُسجّل حركة بكمية صفر وفرق القيمة، وتُضرب طبقات FIFO المتبقية بنفس النسبة.
     *
     * @return array{avg:int, fifo:int} فرق القيمة (موجب = زيادة)
     */
    public function revalue(Item $item, Warehouse $wh, float $factor, string $date, string $sourceType, int $sourceId, array $meta = []): array
    {
        if ($factor <= 0) {
            throw new AccountingException('نسبة إعادة التقييم غير صحيحة.');
        }
        $balance = $this->lockBalance($item, $wh);
        if ($balance->qty <= 0) {
            return ['avg' => 0, 'fifo' => 0];
        }
        $avgOld = Money::toMinor($balance->avg_value);
        $avgDiff = (int) round($avgOld * $factor) - $avgOld;
        $fifoDiff = 0;
        $layers = StockLayer::where('item_id', $item->id)->where('warehouse_id', $wh->id)
            ->where('qty_remaining', '>', 0)->orderBy('id')->lockForUpdate()->get();
        foreach ($layers as $layer) {
            $old = Money::toMinor($layer->remaining_value);
            $new = (int) round($old * $factor);
            $layer->remaining_value = Money::fromMinor($new);
            $layer->save();
            $fifoDiff += $new - $old;
        }
        if ($avgDiff === 0 && $fifoDiff === 0) {
            return ['avg' => 0, 'fifo' => 0];
        }
        $balance->avg_value = Money::fromMinor($avgOld + $avgDiff);
        $balance->fifo_value = Money::fromMinor(Money::toMinor($balance->fifo_value) + $fifoDiff);
        $balance->save();

        StockMovement::create([
            'item_id' => $item->id, 'warehouse_id' => $wh->id, 'movement_date' => $date, 'type' => 'revaluation',
            'qty' => 0, 'cost_avg' => Money::fromMinor($avgDiff), 'cost_fifo' => Money::fromMinor($fifoDiff),
            'qty_after' => $balance->qty, 'source_type' => $sourceType, 'source_id' => $sourceId, 'created_by' => auth()->id(),
        ] + $this->meta($meta));

        return ['avg' => $avgDiff, 'fifo' => $fifoDiff];
    }

    /** تكلفة الوحدة الحالية (بالمتوسط) أو آخر تكلفة شراء إن لم يكن هناك رصيد */
    public function currentUnitCost(Item $item, Warehouse $wh): string
    {
        $b = StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->first();
        if ($b && $b->qty > 0) {
            return Money::fromMinor(intdiv(Money::toMinor($b->avg_value) + intdiv($b->qty, 2), $b->qty));
        }

        return $item->last_cost ?? '0.000';
    }

    public function qtyOf(Item $item, Warehouse $wh): int
    {
        return (int) StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->value('qty');
    }

    /** التكلفة المعتمدة في القيود حسب سياسة السنة المالية */
    public static function official(array $costs, string $date): int
    {
        return static::methodFor($date) === 'fifo' ? $costs['fifo'] : $costs['avg'];
    }

    public static function methodFor(string $date): string
    {
        return FiscalYear::forDate($date)?->valuation_method ?? 'average';
    }

    /** بيانات العرض: document_number, party_type, party_id, party_name, unit_price */
    private function meta(array $meta): array
    {
        return array_intersect_key($meta, array_flip(['document_number', 'party_type', 'party_id', 'party_name', 'unit_price']));
    }

    private function lockBalance(Item $item, Warehouse $wh): StockBalance
    {
        StockBalance::firstOrCreate(['item_id' => $item->id, 'warehouse_id' => $wh->id], ['qty' => 0, 'avg_value' => 0, 'fifo_value' => 0]);

        return StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->lockForUpdate()->first();
    }

    /** نصيب جزء من قيمة: value × part ÷ whole مع التقريب */
    private function share(int $value, int $part, int $whole): int
    {
        return (int) round($value * $part / $whole);
    }
}
