<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'opening' => 'رصيد افتتاحي',
        'adjustment_in' => 'تسوية — فائض',
        'adjustment_out' => 'تسوية — عجز',
        'damage' => 'إتلاف (تالف)',
        'transfer_in' => 'نقل — وارد',
        'transfer_out' => 'نقل — صادر',
        'purchase' => 'مشتريات',
        'purchase_import' => 'استيراد',
        'purchase_return' => 'مردود مشتريات',
        'sale' => 'مبيعات',
        'sales_return' => 'مرتجع مبيعات',
        'revaluation' => 'إعادة تقييم (سعر الصرف)',
    ];

    protected $fillable = [
        'item_id', 'warehouse_id', 'movement_date', 'type', 'qty', 'cost_avg', 'cost_fifo', 'qty_after',
        'source_type', 'source_id', 'document_number', 'party_type', 'party_id', 'party_name', 'unit_price', 'created_by',
    ];

    protected $casts = ['movement_date' => 'date', 'qty' => 'integer', 'qty_after' => 'integer', 'cost_avg' => 'decimal:3', 'cost_fifo' => 'decimal:3', 'unit_price' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** رابط المستند أو الفاتورة التي ولّدت الحركة */
    public function sourceUrl(): ?string
    {
        return match ($this->source_type) {
            'stock_document' => route('stock-docs.show', $this->source_id),
            'purchase_invoice' => route('purchases.show', $this->source_id),
            'purchase_return' => route('purchase-returns.show', $this->source_id),
            'sales_invoice' => route('sales.show', $this->source_id),
            'sales_return' => route('sales-returns.show', $this->source_id),
            default => null,
        };
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
