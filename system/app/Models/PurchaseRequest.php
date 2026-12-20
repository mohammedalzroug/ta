<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب شراء: قائمة الأصناف المطلوب شراؤها (موجودة أو جديدة) — بدون أثر محاسبي */
class PurchaseRequest extends Model
{
    /** [الاسم، اللون] */
    public const STATUSES = [
        'draft' => ['مسودة', 'secondary'],
        'sent' => ['أُرسل للمورد', 'primary'],
        'received' => ['تم الشراء', 'success'],
        'cancelled' => ['ملغى', 'light'],
    ];

    protected $fillable = ['number', 'request_date', 'branch_id', 'supplier_id', 'status', 'notes', 'total', 'purchase_invoice_id', 'created_by'];

    protected $casts = ['request_date' => 'date', 'total' => 'decimal:3'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequestLine::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true);
    }

    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $ids ? $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)) : $q;
    }
}
