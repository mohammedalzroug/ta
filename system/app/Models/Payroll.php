<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Payroll extends Model
{
    public const STATUSES = ['draft' => 'مسودة', 'posted' => 'مُرحّل (مستحق)', 'paid' => 'مصروف'];

    protected $fillable = ['number', 'month', 'status', 'gross', 'deductions', 'net', 'journal_entry_id', 'pay_account_id', 'pay_entry_id', 'posted_at', 'paid_at', 'notes', 'created_by'];

    protected $casts = ['gross' => 'decimal:3', 'deductions' => 'decimal:3', 'net' => 'decimal:3', 'posted_at' => 'datetime', 'paid_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function payEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'pay_entry_id');
    }

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
    }

    public function start(): Carbon
    {
        return Carbon::parse($this->month.'-01')->startOfMonth();
    }

    public function end(): Carbon
    {
        return $this->start()->endOfMonth();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
