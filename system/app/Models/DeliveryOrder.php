<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryOrder extends Model
{
    public const STATUSES = [
        'pending' => ['قيد التوصيل', 'warning'],
        'delivered' => ['وصلت — بانتظار التحصيل', 'info'],
        'settled' => ['تم التحصيل', 'success'],
        'returned' => ['مرتجعة', 'secondary'],
    ];

    protected $fillable = ['sales_invoice_id', 'delivery_company_id', 'branch_id', 'recipient_name', 'recipient_phone', 'address', 'tracking',
        'amount', 'fee', 'status', 'delivered_at', 'delivery_settlement_id', 'sales_return_id', 'notes'];

    protected $casts = ['amount' => 'decimal:3', 'fee' => 'decimal:3', 'delivered_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(DeliveryCompany::class, 'delivery_company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DeliverySettlement::class, 'delivery_settlement_id');
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    /** لم تُحصَّل ولم تُرجع: مبلغها ما زال على شركة التوصيل */
    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'delivered'], true);
    }

    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $q->when($ids, fn ($w) => $w->whereIn('branch_id', $ids));
    }
}
