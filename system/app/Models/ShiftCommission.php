<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftCommission extends Model
{
    public $timestamps = false;

    protected $fillable = ['shift_id', 'commission_rule_id', 'employee_id', 'sales', 'target', 'rate', 'amount'];

    protected $casts = ['sales' => 'decimal:3', 'target' => 'decimal:3', 'rate' => 'decimal:2', 'amount' => 'decimal:3'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'commission_rule_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
