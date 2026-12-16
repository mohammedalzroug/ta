<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'journal_entry_id', 'line_no', 'account_id', 'branch_id', 'entry_date', 'debit', 'credit',
        'currency_code', 'fx_rate', 'fx_debit', 'fx_credit', 'memo',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'debit' => 'decimal:3',
        'credit' => 'decimal:3',
        'fx_rate' => 'decimal:4',
        'fx_debit' => 'decimal:3',
        'fx_credit' => 'decimal:3',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new AccountingException('لا يمكن تعديل سطور قيد مرحّل.'));
        static::deleting(fn () => throw new AccountingException('لا يمكن حذف سطور قيد مرحّل.'));
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
