<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بند تكلفة شحن (شحن، جمرك، تخليص، نقل...) — كل ما يُصرف حتى استلام البضاعة */
class PurchaseCost extends Model
{
    protected $fillable = ['purchase_invoice_id', 'cost_date', 'description', 'currency_code', 'amount', 'fx_rate', 'amount_base', 'pay_account_id', 'supplier_id', 'journal_entry_id', 'created_by'];

    protected $casts = ['cost_date' => 'date', 'amount' => 'decimal:3', 'fx_rate' => 'decimal:4', 'amount_base' => 'decimal:3'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function sourceLabel(): string
    {
        return $this->supplier ? 'آجل على '.$this->supplier->name : ($this->payAccount?->name ?? '');
    }
}
