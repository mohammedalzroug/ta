<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use \App\Models\Concerns\HasAttachments;

    public const SOURCES = [
        'manual' => 'قيد يدوي',
        'reversal' => 'قيد عكسي',
        'opening' => 'أرصدة افتتاحية',
        'stock_opening' => 'أرصدة افتتاحية للمخزون',
        'stock_adjustment' => 'تسوية مخزون',
        'stock_transfer' => 'نقل بضاعة',
        'stock_damage' => 'إتلاف مخزون',
        'custody_issue' => 'صرف عهدة',
        'custody_expense' => 'مصروف من عهدة',
        'custody_refund' => 'رد باقي عهدة',
        'price_update' => 'إعادة تقييم المخزون (سعر الصرف)',
        'voucher' => 'سند صرف / قبض / تحويل',
        'payroll' => 'كشف مرتبات',
        'shift' => 'إقفال وردية',
        'shift_adjust' => 'تسوية عجز/زيادة وردية',
        'card_settlement' => 'تسوية البطاقات المصرفية',
        'delivery_settlement' => 'تحصيل شركة توصيل',
        'delivery_return' => 'إرجاع طلبية توصيل',
        'fixed_asset' => 'شراء أصل ثابت',
        'depreciation' => 'إهلاك الأصول',
        'fx_revaluation' => 'إعادة تقييم أرصدة الدولار',
        'year_close' => 'إقفال السنة المالية',
        'purchase' => 'فاتورة مشتريات محلية',
        'purchase_import' => 'فاتورة استيراد',
        'purchase_cost' => 'تكلفة شحن',
        'purchase_receive' => 'استلام بضاعة مستوردة',
        'purchase_return' => 'مردود مشتريات',
        'supplier_payment' => 'سداد مورد',
        'supplier_opening' => 'رصيد افتتاحي لمورد',
        'sale' => 'فاتورة مبيعات',
        'sales_return' => 'مرتجع مبيعات',
        'customer_receipt' => 'قبض من عميل',
        'customer_opening' => 'رصيد افتتاحي لعميل',
        'fx_pay' => 'شراء عملة — دفع الدينار',
        'fx_receive' => 'شراء عملة — استلام الدولار',
    ];

    /** رابط المستند الذي ولّد القيد (فاتورة، مستند مخزون...) */
    public function sourceUrl(): ?string
    {
        if (! $this->source_id) {
            return null;
        }

        return match (true) {
            str_starts_with($this->source_type, 'stock_') => route('stock-docs.show', $this->source_id),
            str_starts_with($this->source_type, 'custody_') => route('custody.show', $this->source_id),
            in_array($this->source_type, ['purchase', 'purchase_import', 'purchase_receive'], true) => route('purchases.show', $this->source_id),
            $this->source_type === 'purchase_cost' => ($inv = PurchaseCost::find($this->source_id)?->purchase_invoice_id) ? route('purchases.show', $inv) : null,
            $this->source_type === 'supplier_payment' => route('supplier-payments.show', $this->source_id),
            $this->source_type === 'purchase_return' => route('purchase-returns.show', $this->source_id),
            $this->source_type === 'supplier_opening' => route('suppliers.show', $this->source_id),
            $this->source_type === 'sale' => route('sales.show', $this->source_id),
            $this->source_type === 'sales_return' => route('sales-returns.show', $this->source_id),
            $this->source_type === 'customer_receipt' => route('customer-receipts.show', $this->source_id),
            $this->source_type === 'customer_opening' => route('customers.show', $this->source_id),
            in_array($this->source_type, ['fx_pay', 'fx_receive'], true) => route('currency.show', $this->source_id),
            $this->source_type === 'voucher' => route('vouchers.show', $this->source_id),
            $this->source_type === 'payroll' => route('payroll.show', $this->source_id),
            in_array($this->source_type, ['shift', 'shift_adjust'], true) => route('shifts.show', $this->source_id),
            $this->source_type === 'delivery_settlement' => route('delivery.settlements.show', $this->source_id),
            default => null,
        };
    }

    protected $fillable = [
        'number', 'entry_date', 'fiscal_year_id', 'branch_id', 'description', 'reference',
        'source_type', 'source_id', 'status', 'reversal_of_id', 'reversed_by_id', 'total', 'created_by', 'shift_id',
    ];

    protected $casts = ['entry_date' => 'date', 'total' => 'decimal:3'];

    protected static function booted(): void
    {
        // القيود المرحّلة لا تُعدّل ولا تُحذف — التصحيح بقيد عكسي فقط
        static::updating(function (self $entry) {
            $allowed = ['status', 'reversed_by_id', 'updated_at'];
            if (array_diff(array_keys($entry->getDirty()), $allowed)) {
                throw new AccountingException('لا يمكن تعديل قيد مرحّل. استخدم القيد العكسي للتصحيح.');
            }
        });
        static::deleting(function () {
            throw new AccountingException('لا يمكن حذف قيد مرحّل. استخدم القيد العكسي للتصحيح.');
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversed_by_id');
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source_type] ?? $this->source_type;
    }
}
