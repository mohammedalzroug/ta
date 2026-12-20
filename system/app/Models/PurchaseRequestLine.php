<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequestLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_request_id', 'item_id', 'name', 'qty', 'unit_cost', 'sale_price', 'line_total', 'current_qty', 'note'];

    protected $casts = ['qty' => 'integer', 'current_qty' => 'integer', 'unit_cost' => 'decimal:3', 'sale_price' => 'decimal:3', 'line_total' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function isNewItem(): bool
    {
        return $this->item_id === null;
    }
}
