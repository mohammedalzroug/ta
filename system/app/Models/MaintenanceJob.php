<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaintenanceJob extends Model
{
    /** [الاسم, اللون] */
    public const STATUSES = [
        'received' => ['مستلم — بانتظار الفحص', 'secondary'],
        'in_progress' => ['قيد الصيانة', 'primary'],
        'waiting_parts' => ['بانتظار قطعة', 'warning'],
        'ready' => ['جاهز للتسليم', 'success'],
        'delivered' => ['سُلّم للزبون', 'dark'],
        'returned' => ['أُرجع دون إصلاح', 'danger'],
        'cancelled' => ['ملغى', 'light'],
    ];

    /** نوع العمل => [الاسم، الأيقونة، نوع الخدمة في فاتورة البيع] */
    public const TYPES = [
        'maintenance' => ['صيانة', 'bi-tools', 'maintenance'],
        'software' => ['سوفت وير', 'bi-cpu', 'software'],
    ];

    /** الحالات التي يحددها الفني أثناء العمل */
    public const WORK_STATUSES = ['received', 'in_progress', 'waiting_parts', 'ready'];

    protected $fillable = ['number', 'job_type', 'branch_id', 'customer_id', 'customer_name', 'customer_phone', 'device', 'imei', 'problem', 'accessories',
        'condition', 'passcode', 'estimate', 'promised_date', 'technician_id', 'diagnosis', 'status', 'sales_invoice_id', 'ready_at', 'delivered_at', 'created_by'];

    protected $casts = ['estimate' => 'decimal:3', 'promised_date' => 'date', 'ready_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'technician_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MaintenanceJobLog::class)->orderByDesc('id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->job_type][0] ?? 'صيانة';
    }

    public function typeIcon(): string
    {
        return self::TYPES[$this->job_type][1] ?? 'bi-tools';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::WORK_STATUSES, true);
    }

    public function partyName(): string
    {
        return $this->customer?->name ?? $this->customer_name ?? 'زبون';
    }

    public function partyPhone(): ?string
    {
        return $this->customer?->phone ?? $this->customer_phone;
    }

    public function scopeAllowedFor($q, User $user)
    {
        $ids = $user->allowedBranchIds();

        return $q->when($ids, fn ($w) => $w->whereIn('branch_id', $ids));
    }
}
