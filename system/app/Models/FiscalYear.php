<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalYear extends Model
{
    public const METHODS = ['average' => 'المتوسط المرجّح', 'fifo' => 'الوارد أولاً صادر أولاً (FIFO)'];

    protected $fillable = ['name', 'start_date', 'end_date', 'status', 'valuation_method', 'closed_at', 'closing_entry_id', 'closed_by'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'closed_at' => 'datetime'];

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public static function forDate($date): ?self
    {
        return static::query()
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }

    public static function current(): ?self
    {
        return static::forDate(now()->toDateString());
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** سياسة التقييم تُقفل بعد أول قيد في السنة (مبدأ الثبات) */
    public function valuationLocked(): bool
    {
        return $this->entries()->exists();
    }

    public function valuationLabel(): string
    {
        return self::METHODS[$this->valuation_method] ?? $this->valuation_method;
    }
}
