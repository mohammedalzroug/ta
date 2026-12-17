<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    public const REFUNDS = ['cash' => 'رد نقدي', 'credit' => 'خصم من حساب العميل'];

    protected $fillable = [
        'number', 'return_date', 'sales_invoice_id', 'customer_id', 'customer_name', 'warehouse_id', 'branch_id', 'refund_type', 'refund_account_id',
        'currency_code', 'fx_rate', 'total', 'total_base', 'cost_total', 'notes', 'journal_entry_id', 'created_by', 'shift_id',
    ];

    protected $casts = ['return_date' => 'date', 'fx_rate' => 'decimal:4', 'total' => 'decimal:3', 'total_base' => 'decimal:3', 'cost_total' => 'decimal:3'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function refundAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'refund_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refundLabel(): string
    {
        return self::REFUNDS[$this->refund_type] ?? $this->refund_type;
    }

    public function partyName(): string
    {
        return $this->customer?->name ?? ($this->customer_name ?: 'زبون نقدي');
    }

    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $q->when($ids, fn ($w) => $w->whereIn('branch_id', $ids));
    }
}
