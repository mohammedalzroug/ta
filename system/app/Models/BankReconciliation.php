<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    protected $fillable = ['account_id', 'statement_date', 'statement_balance', 'book_balance', 'cleared_balance', 'status', 'notes', 'created_by', 'completed_at'];

    protected $casts = ['statement_date' => 'date', 'statement_balance' => 'decimal:3', 'book_balance' => 'decimal:3', 'cleared_balance' => 'decimal:3', 'completed_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
