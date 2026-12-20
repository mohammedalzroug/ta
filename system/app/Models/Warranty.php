<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ضمان صنف مباع: من تاريخ الفاتورة حتى نهاية مدة الضمان المحددة في بطاقة الصنف */
class Warranty extends Model
{
    protected $fillable = [
        'item_id', 'sales_invoice_id', 'sales_invoice_line_id', 'branch_id', 'customer_id', 'customer_name', 'customer_phone',
        'imei', 'qty', 'period_label', 'start_date', 'end_date', 'status', 'sales_return_id', 'returned_at',
    ];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'returned_at' => 'date'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function scopeAllowedFor(Builder $q, User $user): Builder
    {
        return $q->when($user->allowedBranchIds(), fn ($w, $ids) => $w->whereIn('branch_id', $ids));
    }

    public function partyName(): string
    {
        return $this->customer?->name ?? $this->customer_name ?? 'زبون نقدي';
    }

    public function partyPhone(): ?string
    {
        return $this->customer?->phone ?? $this->customer_phone;
    }

    public function isValid(?string $on = null): bool
    {
        return $this->status === 'active' && $this->end_date->toDateString() >= ($on ?? now()->toDateString());
    }

    public function daysLeft(): int
    {
        return max(0, (int) now()->startOfDay()->diffInDays($this->end_date, false));
    }

    /** [النص, لون الشارة] */
    public function state(): array
    {
        if ($this->status === 'returned') {
            return ['أُرجع الصنف', 'secondary'];
        }

        return $this->isValid()
            ? ['ساري — متبقٍ '.$this->daysLeft().' يوم', 'success']
            : ['منتهي الضمان', 'danger'];
    }
}
