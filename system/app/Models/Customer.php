<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['code', 'name', 'phone', 'currency_code', 'account_id', 'payment_days', 'credit_limit', 'address', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'payment_days' => 'integer', 'credit_limit' => 'decimal:3'];

    protected $attributes = ['is_active' => true, 'currency_code' => 'LYD', 'payment_days' => 30];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CustomerReceipt::class);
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
        $max = static::query()->where('code', 'like', 'C%')->pluck('code')->map(fn ($c) => (int) substr($c, 1))->max() ?? 0;

        return 'C'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
