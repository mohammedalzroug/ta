<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseInvoiceLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_invoice_id', 'item_id', 'qty', 'unit_price', 'line_total', 'line_base', 'cost_share', 'unit_cost', 'total_cost', 'sale_price', 'imei'];

    protected $casts = [
        'qty' => 'integer', 'unit_price' => 'decimal:3', 'line_total' => 'decimal:3', 'line_base' => 'decimal:3',
        'cost_share' => 'decimal:3', 'unit_cost' => 'decimal:3', 'total_cost' => 'decimal:3', 'sale_price' => 'decimal:3',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }
}
