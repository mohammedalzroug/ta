<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Services\NumberSequence;
use App\Models\PurchaseRequest;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** إنشاء وتعديل طلبات الشراء — مستند تخطيط بلا قيود ولا حركة مخزون */
class PurchaseRequestService
{
    public function save(array $data, User $user, ?PurchaseRequest $req = null): PurchaseRequest
    {
        if ($req && ! $req->isOpen()) {
            throw new AccountingException('لا يمكن تعديل طلب مغلق.');
        }
        $lines = [];
        foreach ($data['lines'] ?? [] as $l) {
            $qty = (int) ($l['qty'] ?? 0);
            $item = ! empty($l['item_id']) ? Item::find($l['item_id']) : null;
            $name = trim((string) ($l['name'] ?? ''));
            if ($qty <= 0 || (! $item && $name === '')) {
                continue;
            }
            $cost = isset($l['unit_cost']) && $l['unit_cost'] !== '' ? Money::toMinor($l['unit_cost']) : ($item?->last_cost !== null ? Money::toMinor($item->last_cost) : null);
            $sale = isset($l['sale_price']) && $l['sale_price'] !== '' ? Money::normalize($l['sale_price']) : $item?->sale_price;
            if (($cost !== null && $cost < 0) || ($sale !== null && (float) $sale < 0)) {
                throw new AccountingException('الأسعار لا يمكن أن تكون سالبة.');
            }
            $lines[] = [
                'item_id' => $item?->id, 'name' => $item?->name ?? $name, 'qty' => $qty,
                'unit_cost' => $cost !== null ? Money::fromMinor($cost) : null, 'sale_price' => $sale,
                'line_total' => Money::fromMinor(($cost ?? 0) * $qty),
                'current_qty' => $item ? (int) StockBalance::where('item_id', $item->id)->sum('qty') : null,
                'note' => trim((string) ($l['note'] ?? '')) ?: null,
            ];
        }
        if (! $lines) {
            throw new AccountingException('أضف صنفاً واحداً على الأقل بكمية أكبر من صفر.');
        }
        $supplier = ! empty($data['supplier_id']) ? Supplier::find($data['supplier_id']) : null;
        $total = array_sum(array_map(fn ($l) => Money::toMinor($l['line_total']), $lines));

        return DB::transaction(function () use ($data, $user, $req, $lines, $supplier, $total) {
            $attrs = ['request_date' => $data['request_date'] ?? now()->toDateString(), 'supplier_id' => $supplier?->id,
                'notes' => $data['notes'] ?? null, 'total' => Money::fromMinor($total)];
            if ($req) {
                $req->update($attrs);
                $req->lines()->delete();
            } else {
                $year = now()->format('Y');
                $req = PurchaseRequest::create($attrs + [
                    'number' => sprintf('PR-%s-%05d', $year, NumberSequence::next('purchase_request.'.$year)),
                    'branch_id' => $user->branch_id, 'status' => 'draft', 'created_by' => $user->id,
                ]);
            }
            $req->lines()->createMany($lines);
            AuditLog::record('purchase_request.save', "طلب شراء {$req->number}", $req, ['lines' => count($lines), 'total' => $req->total]);

            return $req->fresh('lines');
        });
    }

    public function setStatus(PurchaseRequest $req, string $status, User $user): PurchaseRequest
    {
        if (! isset(PurchaseRequest::STATUSES[$status]) || $status === 'draft') {
            throw new AccountingException('حالة غير صحيحة.');
        }
        if (! $req->isOpen()) {
            throw new AccountingException('الطلب مغلق.');
        }
        $req->update(['status' => $status]);
        AuditLog::record('purchase_request.status', "طلب شراء {$req->number}: {$req->statusLabel()}", $req);

        return $req;
    }
}
