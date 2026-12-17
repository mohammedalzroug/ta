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
        'transfer_in' => 'نقل — وارد',
        'transfer_out' => 'نقل — صادر',
        'purchase' => 'مشتريات',
        'sale' => 'مبيعات',
    ];

    protected $fillable = [
        'item_id', 'warehouse_id', 'movement_date', 'type', 'qty', 'cost_avg', 'cost_fifo', 'qty_after',
        'source_type', 'source_id', 'created_by',
    ];

    protected $casts = ['movement_date' => 'date', 'qty' => 'integer', 'qty_after' => 'integer', 'cost_avg' => 'decimal:3', 'cost_fifo' => 'decimal:3'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
