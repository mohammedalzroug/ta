<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['code', 'name', 'phone', 'currency_code', 'account_id', 'payment_days', 'address', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'payment_days' => 'integer'];

    protected $attributes = ['is_active' => true, 'currency_code' => 'LYD', 'payment_days' => 30];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function isForeign(): bool
    {
        return $this->currency_code !== Currency::BASE;
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);

        return $q->when($term !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$term}%")
            ->orWhere('phone', 'like', "%{$term}%")->orWhere('code', $term)));
    }

    public static function nextCode(): string
    {
        $max = static::query()->where('code', 'like', 'S%')->pluck('code')->map(fn ($c) => (int) substr($c, 1))->max() ?? 0;

        return 'S'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
