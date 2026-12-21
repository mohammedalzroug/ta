<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\PurchaseInvoiceLine;
use App\Models\SalesReturnLine;
use App\Models\User;
use App\Services\Inventory\StockDocumentService;
use App\Services\Purchasing\PurchaseReturnService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * الأجهزة المعطوبة المرتجعة من الزبائن: موظف المبيعات يتحقق من الضمان ويعمل مرتجعاً عادياً ويعلّم الجهاز «معطوب»،
 * فيدخل المخزون وينتظر قرار المحاسب: إتلاف (مصروف التالف)، أو إرجاع للمورد (مردود مشتريات)، أو صالح للبيع.
 */
class DefectiveService
{
    public function __construct(private StockDocumentService $stock, private PurchaseReturnService $purchaseReturns) {}

    /** فاتورة الشراء التي دخل بها الجهاز (بالـ IMEI) إن كان يمكن الإرجاع عليها */
    public function sourcePurchase(SalesReturnLine $line): ?PurchaseInvoiceLine
    {
        $imei = trim((string) $line->imei);
        if ($imei === '') {
            return null;
        }
        $first = preg_split('/[\s,،]+/u', $imei)[0];

        return PurchaseInvoiceLine::with('invoice.supplier')->where('item_id', $line->item_id)->where('imei', 'like', "%{$first}%")
            ->latest('id')->get()->first(fn (PurchaseInvoiceLine $p) => $p->invoice && $p->invoice->canReturn()
                && $p->qty - ($p->invoice->returnedQty()[$p->id] ?? 0) >= $line->qty);
    }

    public function damage(SalesReturnLine $line, User $user, ?string $notes = null): SalesReturnLine
    {
        return $this->decide($line, $user, function (SalesReturnLine $l) use ($notes) {
            $ret = $l->salesReturn;
            $doc = $this->stock->postDamage([
                'doc_date' => now()->toDateString(), 'warehouse_id' => $ret->warehouse_id,
                'notes' => trim("جهاز معطوب من المرتجع {$ret->number} ".($notes ?? '')),
                'lines' => [['item_id' => $l->item_id, 'qty' => $l->qty, 'imei' => $l->imei]],
            ]);

            return ['damaged', 'stock_document', $doc->id];
        }, $notes);
    }

    /**
     * إرجاع للمورد: على فاتورة الشراء الأصلية إن وُجدت بالـ IMEI، وإلا مردود حر على المورد المختار بالسعر المدخل.
     *
     * @param array{supplier_id?:int|null, unit_price?:mixed, fx_rate?:mixed, notes?:string|null} $data
     */
    public function toSupplier(SalesReturnLine $line, User $user, array $data = []): SalesReturnLine
    {
        return $this->decide($line, $user, function (SalesReturnLine $l) use ($user, $data) {
            $ret = $l->salesReturn;
            $src = $this->sourcePurchase($l);
            $notes = trim("جهاز معطوب (ضمان) من المرتجع {$ret->number} ".($data['notes'] ?? ''));
            $payload = ['return_date' => now()->toDateString(), 'warehouse_id' => $ret->warehouse_id, 'refund_type' => 'supplier', 'notes' => $notes];
            if ($src && (empty($data['supplier_id']) || (int) $data['supplier_id'] === $src->invoice->supplier_id)) {
                $payload += ['purchase_invoice_id' => $src->purchase_invoice_id,
                    'lines' => [['invoice_line_id' => $src->id, 'qty' => $l->qty, 'imei' => $l->imei]]];
            } else {
                if (empty($data['supplier_id'])) {
                    throw new AccountingException('اختر المورد الذي يُرجع له الجهاز.');
                }
                $price = $data['unit_price'] ?? null;
                if ($price === null || $price === '') {
                    $price = Money::fromMinor((int) round(Money::toMinor($l->cost) / max(1, $l->qty)));
                }
                $payload += ['supplier_id' => $data['supplier_id'], 'fx_rate' => $data['fx_rate'] ?? null,
                    'lines' => [['item_id' => $l->item_id, 'qty' => $l->qty, 'unit_price' => $price, 'imei' => $l->imei]]];
            }
            $pr = $this->purchaseReturns->post($payload, $user);

            return ['supplier', 'purchase_return', $pr->id];
        }, $data['notes'] ?? null);
    }

    /** الجهاز سليم أو أُصلح: يبقى في المخزون ويُباع عادياً */
    public function restock(SalesReturnLine $line, User $user, ?string $notes = null): SalesReturnLine
    {
        return $this->decide($line, $user, fn () => ['restocked', null, null], $notes);
    }

    private function decide(SalesReturnLine $line, User $user, callable $action, ?string $notes): SalesReturnLine
    {
        return DB::transaction(function () use ($line, $user, $action, $notes) {
            $l = SalesReturnLine::with('salesReturn', 'item')->lockForUpdate()->findOrFail($line->id);
            if ($l->defect_status !== 'pending') {
                throw new AccountingException('تم اتخاذ قرار بشأن هذا الجهاز من قبل.');
            }
            $ids = $user->allowedBranchIds();
            if ($ids && ! in_array($l->salesReturn->branch_id, $ids, true)) {
                throw new AccountingException('المرتجع من فرع خارج صلاحياتك.');
            }
            [$status, $docType, $docId] = $action($l);
            $l->update(['defect_status' => $status, 'defect_doc_type' => $docType, 'defect_doc_id' => $docId,
                'defect_decided_by' => $user->id, 'defect_decided_at' => now(), 'defect_notes' => $notes ?: null]);
            AuditLog::record('defective.'.$status, "قرار جهاز معطوب ({$l->item->name}) من المرتجع {$l->salesReturn->number}: ".SalesReturnLine::DEFECT[$status][0], $l->salesReturn);

            return $l;
        });
    }
}
