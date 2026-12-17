<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDocumentLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_document_id', 'item_id', 'qty', 'system_qty', 'counted_qty', 'unit_cost', 'total_cost', 'imei', 'notes'];

    protected $casts = ['qty' => 'integer', 'system_qty' => 'integer', 'counted_qty' => 'integer', 'unit_cost' => 'decimal:3', 'total_cost' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
