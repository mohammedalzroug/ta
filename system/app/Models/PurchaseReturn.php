<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    public const REFUNDS = ['supplier' => 'خصم من حساب المورد', 'cash' => 'استرداد نقدي'];

    protected $fillable = [
        'number', 'return_date', 'purchase_invoice_id', 'supplier_id', 'warehouse_id', 'branch_id', 'refund_type', 'refund_account_id',
        'currency_code', 'fx_rate', 'total', 'total_base', 'cost_total', 'diff', 'notes', 'journal_entry_id', 'created_by',
    ];

    protected $casts = [
        'return_date' => 'date', 'fx_rate' => 'decimal:4', 'total' => 'decimal:3', 'total_base' => 'decimal:3',
        'cost_total' => 'decimal:3', 'diff' => 'decimal:3',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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
        return $this->supplier?->name ?? 'مشتريات نقدية';
    }

    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $q->when($ids, fn ($w) => $w->whereIn('branch_id', $ids));
    }
}
