<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesInvoiceLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_invoice_id', 'item_id', 'qty', 'unit_price', 'line_total', 'net_total', 'line_base', 'unit_cost', 'cost_total', 'imei', 'warranty_until'];

    protected $casts = [
        'qty' => 'integer', 'unit_price' => 'decimal:3', 'line_total' => 'decimal:3', 'net_total' => 'decimal:3',
        'line_base' => 'decimal:3', 'unit_cost' => 'decimal:3', 'cost_total' => 'decimal:3',
        'warranty_until' => 'date',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** سعر القطعة الصافي بعد خصم الفاتورة (بعملة الفاتورة) */
    public function netUnit(): string
    {
        return \App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($this->net_total) / max(1, $this->qty)));
    }
}
