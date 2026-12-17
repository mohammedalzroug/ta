<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedAsset extends Model
{
    public const FUNDING = [
        'cash' => 'شراء الآن من صندوق أو مصرف',
        'opening' => 'أصل قائم (رصيد افتتاحي)',
        'existing' => 'مسجّل مسبقاً في حساب الأصل (بسند صرف)',
    ];

    protected $fillable = ['code', 'name', 'asset_category_id', 'branch_id', 'acquired_at', 'cost', 'salvage', 'accumulated', 'depreciated_to', 'funding', 'journal_entry_id', 'is_active', 'notes'];

    protected $casts = ['acquired_at' => 'date', 'depreciated_to' => 'date', 'cost' => 'decimal:3', 'salvage' => 'decimal:3', 'accumulated' => 'decimal:3', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** القيمة الدفترية = التكلفة − مجمع الإهلاك */
    public function bookValue(): string
    {
        return Money::fromMinor(Money::toMinor($this->cost) - Money::toMinor($this->accumulated));
    }

    public static function nextCode(): string
    {
        $max = static::query()->where('code', 'like', 'FA%')->pluck('code')->map(fn ($c) => (int) substr($c, 2))->max() ?? 0;

        return sprintf('FA%03d', $max + 1);
    }
}
