<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReceipt extends Model
{
    protected $fillable = [
        'number', 'receipt_date', 'customer_id', 'account_id', 'currency_code', 'amount', 'fx_rate', 'received_base', 'customer_base', 'fx_diff',
        'branch_id', 'notes', 'journal_entry_id', 'created_by', 'shift_id',
    ];

    protected $casts = [
        'receipt_date' => 'date', 'amount' => 'decimal:3', 'fx_rate' => 'decimal:4', 'received_base' => 'decimal:3',
        'customer_base' => 'decimal:3', 'fx_diff' => 'decimal:3',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
