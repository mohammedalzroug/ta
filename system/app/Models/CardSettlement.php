<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardSettlement extends Model
{
    protected $fillable = ['number', 'settle_date', 'branch_id', 'card_sales', 'gross', 'rate', 'fee', 'net', 'notes', 'journal_entry_id', 'created_by', 'per_branch'];

    protected $casts = ['settle_date' => 'date', 'card_sales' => 'decimal:3', 'gross' => 'decimal:3', 'rate' => 'decimal:3', 'fee' => 'decimal:3', 'net' => 'decimal:3'];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
