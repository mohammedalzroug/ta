<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExchangeRate extends Model
{
    protected $fillable = ['currency_code', 'rate_date', 'rate', 'note', 'created_by'];

    protected $casts = ['rate_date' => 'date', 'rate' => 'decimal:4'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** آخر سعر مسجّل في التاريخ المحدد أو قبله */
    public static function latestFor(string $currency, $date = null): ?self
    {
        return static::query()
            ->where('currency_code', $currency)
            ->whereDate('rate_date', '<=', $date ?? now()->toDateString())
            ->orderByDesc('rate_date')
            ->first();
    }

    public static function rateFor(string $currency, $date = null): ?string
    {
        if ($currency === Currency::BASE) {
            return '1.0000';
        }

        return static::latestFor($currency, $date)?->rate;
    }
}
