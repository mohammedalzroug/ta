<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLayer extends Model
{
    public $timestamps = false;

    protected $fillable = ['item_id', 'warehouse_id', 'movement_id', 'layer_date', 'qty_in', 'qty_remaining', 'remaining_value'];

    protected $casts = ['qty_in' => 'integer', 'qty_remaining' => 'integer', 'remaining_value' => 'decimal:3'];
}
