<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryCompany extends Model
{
    protected $fillable = ['name', 'phone', 'account_id', 'default_fee', 'is_active', 'notes'];

    protected $casts = ['default_fee' => 'decimal:3', 'is_active' => 'boolean'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
