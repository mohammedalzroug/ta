<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** باركودات إضافية للصنف (نفس الصنف قد يصل بأكثر من باركود من الموردين) */
class ItemBarcode extends Model
{
    protected $fillable = ['item_id', 'barcode'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
