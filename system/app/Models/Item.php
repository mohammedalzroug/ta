<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $fillable = [
        'code', 'name', 'category_id', 'barcode', 'unit', 'sale_price', 'wholesale_price', 'min_qty',
        'is_spare_part', 'track_imei', 'image', 'last_cost', 'is_active', 'description',
    ];

    protected $casts = [
        'sale_price' => 'decimal:3',
        'wholesale_price' => 'decimal:3',
        'last_cost' => 'decimal:3',
        'is_spare_part' => 'boolean',
        'track_imei' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $attributes = ['is_active' => true, 'unit' => 'قطعة', 'min_qty' => 0];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function imageUrl(): ?string
    {
        return $this->image ? asset('uploads/items/'.$this->image) : null;
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
            ->orWhere('code', $term)->orWhere('barcode', $term));
    }

    public static function nextCode(): string
    {
        $max = static::query()->where('code', 'like', 'P%')->pluck('code')
            ->map(fn ($c) => (int) substr($c, 1))->max() ?? 0;

        return 'P'.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }
}
