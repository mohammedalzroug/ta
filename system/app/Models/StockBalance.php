<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = ['item_id', 'warehouse_id', 'qty', 'avg_value', 'fifo_value'];

    protected $casts = ['qty' => 'integer', 'avg_value' => 'decimal:3', 'fifo_value' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
