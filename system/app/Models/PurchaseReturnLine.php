<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_return_id', 'purchase_invoice_line_id', 'item_id', 'qty', 'unit_price', 'line_total', 'line_base', 'cost', 'imei'];

    protected $casts = ['qty' => 'integer', 'unit_price' => 'decimal:3', 'line_total' => 'decimal:3', 'line_base' => 'decimal:3', 'cost' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceLine::class, 'purchase_invoice_line_id');
    }
}
