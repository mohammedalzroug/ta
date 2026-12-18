<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    protected $fillable = ['number', 'payment_date', 'supplier_id', 'pay_account_id', 'method', 'reference', 'currency_code', 'amount', 'paid_base', 'supplier_base', 'fx_diff', 'branch_id', 'notes', 'journal_entry_id', 'created_by'];

    protected $casts = ['payment_date' => 'date', 'amount' => 'decimal:3', 'paid_base' => 'decimal:3', 'supplier_base' => 'decimal:3', 'fx_diff' => 'decimal:3'];

    public function methodLabel(): string
    {
        return PurchasePayment::METHODS[$this->method] ?? 'نقداً';
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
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
