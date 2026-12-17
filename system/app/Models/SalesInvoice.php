<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesInvoice extends Model
{
    public const KINDS = ['pos' => ['فاتورة مبيعات', 'PS'], 'wholesale' => ['فاتورة جملة', 'WS']];

    public const METHODS = ['cash' => 'نقداً', 'card' => 'بطاقة مصرفية', 'transfer' => 'تحويل / حوالة', 'credit' => 'آجل', 'delivery' => 'توصيل (عند الاستلام)',
        'usd' => 'دولار نقداً', 'change' => 'الباقي المُرجع بالدينار'];

    protected $fillable = [
        'number', 'kind', 'status', 'invoice_date', 'due_date', 'customer_id', 'customer_name', 'customer_phone', 'currency_code', 'fx_rate',
        'warehouse_id', 'branch_id', 'subtotal', 'discount', 'total', 'total_base', 'credit_amount', 'cost_total', 'seller_id', 'notes',
        'journal_entry_id', 'created_by', 'shift_id', 'client_uuid',
    ];

    protected $casts = [
        'invoice_date' => 'date', 'due_date' => 'date', 'fx_rate' => 'decimal:4', 'subtotal' => 'decimal:3', 'discount' => 'decimal:3',
        'total' => 'decimal:3', 'total_base' => 'decimal:3', 'credit_amount' => 'decimal:3', 'cost_total' => 'decimal:3',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(SalesInvoiceService::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class);
    }

    public function delivery(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DeliveryOrder::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0];
    }

    public function partyName(): string
    {
        return $this->customer?->name ?? ($this->customer_name ?: 'زبون نقدي');
    }

    public function isUsd(): bool
    {
        return $this->currency_code === 'USD';
    }

    public function paymentSummary(): string
    {
        return $this->payments->where('method', '!=', 'change')->map(fn ($p) => self::METHODS[$p->method] ?? $p->method)->unique()->implode(' + ');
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

    /** الكميات المرتجعة لكل سطر [line_id => qty] */
    public function returnedQty(): array
    {
        return SalesReturnLine::whereIn('sales_return_id', $this->returns()->pluck('id'))
            ->selectRaw('sales_invoice_line_id, SUM(qty) as q')->groupBy('sales_invoice_line_id')
            ->pluck('q', 'sales_invoice_line_id')->map(fn ($q) => (int) $q)->all();
    }
}
