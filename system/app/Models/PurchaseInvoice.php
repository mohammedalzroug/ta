<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseInvoice extends Model
{
    use \App\Models\Concerns\HasAttachments;

    public const KINDS = ['local' => ['فاتورة مشتريات محلية', 'PL'], 'import' => ['فاتورة استيراد', 'IM']];

    public const STATUSES = ['posted' => 'مرحّلة', 'in_transit' => 'في الطريق', 'received' => 'مستلمة', 'cancelled' => 'ملغاة'];

    protected $fillable = [
        'number', 'kind', 'status', 'invoice_date', 'due_date', 'supplier_id', 'supplier_ref', 'payment_type', 'pay_account_id',
        'currency_code', 'fx_rate', 'warehouse_id', 'branch_id', 'subtotal', 'subtotal_base', 'costs_base', 'total_cost',
        'received_date', 'journal_entry_id', 'receive_entry_id', 'notes', 'created_by', 'received_by',
        'cancelled_date', 'cancel_reason', 'cancelled_by',
    ];

    protected $casts = [
        'invoice_date' => 'date', 'due_date' => 'date', 'received_date' => 'date', 'cancelled_date' => 'date', 'fx_rate' => 'decimal:4',
        'subtotal' => 'decimal:3', 'subtotal_base' => 'decimal:3', 'costs_base' => 'decimal:3', 'total_cost' => 'decimal:3',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceLine::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class)->orderBy('id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(PurchaseCost::class)->orderBy('id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function payAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pay_account_id');
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PurchasePayment::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function receiveEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'receive_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isImport(): bool
    {
        return $this->kind === 'import';
    }

    public function inTransit(): bool
    {
        return $this->status === 'in_transit';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** يمكن إرجاع جزء منها: مرحّلة (محلية) أو مستلمة (استيراد) */
    public function canReturn(): bool
    {
        return in_array($this->status, ['posted', 'received'], true);
    }

    /** الكميات المرتجعة سابقاً لكل سطر [line_id => qty] */
    public function returnedQty(): array
    {
        return PurchaseReturnLine::whereIn('purchase_return_id', $this->returns()->pluck('id'))
            ->selectRaw('purchase_invoice_line_id, SUM(qty) as q')->groupBy('purchase_invoice_line_id')
            ->pluck('q', 'purchase_invoice_line_id')->map(fn ($q) => (int) $q)->all();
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

    public function totalQty(): int
    {
        return (int) $this->lines->sum('qty');
    }
}
