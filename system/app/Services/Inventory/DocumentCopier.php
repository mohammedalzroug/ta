<?php

namespace App\Services\Inventory;

use App\Models\StockDocument;
use App\Models\User;

/**
 * نسخ أصناف أي مستند إلى مستند جديد من نوع آخر.
 * المرجع بصيغة "نوع:رقم" مثل stock:12 أو purchase:5 — وستُضاف فواتير المبيعات هنا لاحقاً (sale:9).
 *
 * @return array{source_label:string, warehouse_id:?int, to_warehouse_id:?int, notes:string, lines:list<array>}|null
 */
class DocumentCopier
{
    public function fromRef(?string $ref, User $user): ?array
    {
        if (! $ref || ! str_contains($ref, ':')) {
            return null;
        }
        [$kind, $id] = explode(':', $ref, 2);

        return match ($kind) {
            'stock' => $this->fromStockDocument((int) $id, $user),
            'purchase' => $this->fromPurchase((int) $id, $user),
            'sale' => $this->fromSale((int) $id, $user),
            default => null,
        };
    }

    private function fromStockDocument(int $id, User $user): ?array
    {
        $doc = StockDocument::with(['lines', 'toWarehouse'])->find($id);
        if (! $doc) {
            return null;
        }
        $branchIds = $user->allowedBranchIds();
        abort_if($branchIds && ! in_array($doc->branch_id, $branchIds, true) && ! in_array($doc->toWarehouse?->branch_id, $branchIds, true), 403);

        $lines = [];
        foreach ($doc->lines as $l) {
            // من الجرد تُنسخ الكمية الفعلية المعدودة، ومن غيره الكمية نفسها
            $qty = $doc->type === 'adjustment' ? (int) $l->counted_qty : abs($l->qty);
            if ($qty <= 0) {
                continue;
            }
            $lines[] = ['item_id' => $l->item_id, 'qty' => $qty, 'unit_cost' => $l->unit_cost, 'imei' => $l->imei];
        }

        return [
            'source_label' => $doc->typeLabel().' '.$doc->number,
            'warehouse_id' => $doc->warehouse_id,
            'to_warehouse_id' => $doc->to_warehouse_id,
            'notes' => 'نسخة من '.$doc->number,
            'currency' => 'LYD',
            'lines' => $lines,
        ];
    }

    private function fromPurchase(int $id, User $user): ?array
    {
        $inv = \App\Models\PurchaseInvoice::with('lines')->find($id);
        if (! $inv) {
            return null;
        }
        $branchIds = $user->allowedBranchIds();
        abort_if($branchIds && ! in_array($inv->branch_id, $branchIds, true), 403);

        return [
            'source_label' => $inv->kindLabel().' '.$inv->number,
            'warehouse_id' => $inv->warehouse_id,
            'to_warehouse_id' => null,
            'notes' => 'نسخة من '.$inv->number,
            'currency' => $inv->currency_code,
            'supplier_id' => $inv->supplier_id,
            'lines' => $inv->lines->map(fn ($l) => [
                'item_id' => $l->item_id, 'qty' => $l->qty, 'unit_price' => $l->unit_price, 'unit_cost' => $l->unit_cost, 'imei' => $l->imei,
            ])->all(),
        ];
    }

    private function fromSale(int $id, User $user): ?array
    {
        $inv = \App\Models\SalesInvoice::with('lines')->find($id);
        if (! $inv) {
            return null;
        }
        $branchIds = $user->allowedBranchIds();
        abort_if($branchIds && ! in_array($inv->branch_id, $branchIds, true), 403);

        return [
            'source_label' => $inv->kindLabel().' '.$inv->number,
            'warehouse_id' => $inv->warehouse_id,
            'to_warehouse_id' => null,
            'notes' => 'نسخة من '.$inv->number,
            'currency' => $inv->currency_code,
            'customer_id' => $inv->customer_id,
            'lines' => $inv->lines->map(fn ($l) => [
                'item_id' => $l->item_id, 'qty' => $l->qty, 'unit_price' => $l->unit_price, 'unit_cost' => $l->unit_cost, 'imei' => $l->imei,
            ])->all(),
        ];
    }
}
