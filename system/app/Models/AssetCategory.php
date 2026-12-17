<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تصنيف الأصول الثابتة ونسبة إهلاكه السنوية (قسط ثابت) وحساباه */
class AssetCategory extends Model
{
    protected $fillable = ['name', 'rate', 'asset_account_id', 'accum_account_id', 'is_active'];

    protected $casts = ['rate' => 'decimal:2', 'is_active' => 'boolean'];

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    public function accumAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accum_account_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FixedAsset::class);
    }
}
