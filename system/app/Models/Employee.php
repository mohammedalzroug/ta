<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    protected $fillable = [
        'code', 'name', 'phone', 'job_title', 'branch_id', 'user_id', 'base_salary', 'is_technician', 'technician_rate',
        'payable_account_id', 'advance_account_id', 'shortage_account_id', 'customer_id', 'hired_at', 'notes', 'is_active',
        'advance_installment', 'customer_installment', 'work_start', 'work_end',
    ];

    protected $casts = [
        'base_salary' => 'decimal:3', 'advance_installment' => 'decimal:3', 'customer_installment' => 'decimal:3', 'technician_rate' => 'decimal:2', 'is_technician' => 'boolean', 'is_active' => 'boolean', 'hired_at' => 'date',
    ];

    protected $attributes = ['is_active' => true, 'is_technician' => false, 'base_salary' => 0, 'technician_rate' => 0];

    /** ساعات الدوام: من الموظف أو من الإعدادات العامة */
    public function workStart(): string
    {
        return $this->work_start ?: setting('work_start', '09:00');
    }

    public function workEnd(): string
    {
        return $this->work_end ?: setting('work_end', '17:00');
    }

    /** ساعات الدوام اليومية */
    public function dailyHours(): float
    {
        $m = fn ($t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $d = $m($this->workEnd()) - $m($this->workStart());

        return max(1, ($d > 0 ? $d : $d + 1440) / 60);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payable_account_id');
    }

    public function advanceAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'advance_account_id');
    }

    public function shortageAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'shortage_account_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeTechnicians($q)
    {
        return $q->where('is_technician', true)->where('is_active', true);
    }

    public static function forUser(?User $user): ?self
    {
        return $user ? static::where('user_id', $user->id)->first() : null;
    }

    public static function nextCode(): string
    {
        $max = 0;
        foreach (static::pluck('code') as $c) {
            $max = max($max, (int) preg_replace('/\D/', '', $c));
        }

        return sprintf('E%03d', $max + 1);
    }
}
