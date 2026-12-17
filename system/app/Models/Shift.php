<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $fillable = [
        'number', 'user_id', 'branch_id', 'cash_account_id', 'status', 'opened_at', 'closed_at', 'close_date', 'expected_cash', 'counted_cash',
        'difference', 'shortage_to', 'commission', 'summary', 'notes', 'journal_entry_id', 'closed_by',
    ];

    protected $casts = [
        'opened_at' => 'datetime', 'closed_at' => 'datetime', 'close_date' => 'date', 'expected_cash' => 'decimal:3', 'counted_cash' => 'decimal:3',
        'difference' => 'decimal:3', 'commission' => 'decimal:3', 'summary' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(ShiftCommission::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public static function openFor(User $user): ?self
    {
        return static::where('user_id', $user->id)->where('status', 'open')->latest('id')->first();
    }
}
