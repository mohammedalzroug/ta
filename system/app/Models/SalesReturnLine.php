<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_return_id', 'sales_invoice_line_id', 'item_id', 'qty', 'unit_price', 'line_total', 'line_base', 'cost', 'imei',
        'defective', 'defect_status', 'defect_doc_type', 'defect_doc_id', 'defect_decided_by', 'defect_decided_at', 'defect_notes'];

    public const DEFECT = [
        'pending' => ['بانتظار قرار المحاسب', 'warning'],
        'damaged' => ['أُتلف', 'danger'],
        'supplier' => ['أُرجع للمورد', 'primary'],
        'restocked' => ['صالح للبيع', 'success'],
    ];

    protected $casts = ['qty' => 'integer', 'unit_price' => 'decimal:3', 'line_total' => 'decimal:3', 'line_base' => 'decimal:3', 'cost' => 'decimal:3', 'defective' => 'boolean', 'defect_decided_at' => 'datetime'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'defect_decided_by');
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
    }

    /** رابط مستند القرار (الإتلاف أو مردود المشتريات) */
    public function decisionUrl(): ?string
    {
        return match ($this->defect_doc_type) {
            'stock_document' => route('stock-docs.show', $this->defect_doc_id),
            'purchase_return' => route('purchase-returns.show', $this->defect_doc_id),
            default => null,
        };
    }
}
