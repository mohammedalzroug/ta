<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    public $timestamps = false;

    public const MONEY = ['base_salary', 'bonus', 'commissions', 'technician_shares', 'gross', 'advance_deduction', 'customer_deduction', 'shortage_deduction', 'penalty', 'net'];

    protected $fillable = ['payroll_id', 'employee_id', 'base_salary', 'bonus', 'commissions', 'technician_shares', 'gross', 'advance_deduction',
        'customer_deduction', 'shortage_deduction', 'penalty', 'net', 'notes'];

    protected $casts = ['base_salary' => 'decimal:3', 'bonus' => 'decimal:3', 'commissions' => 'decimal:3', 'technician_shares' => 'decimal:3', 'gross' => 'decimal:3',
        'advance_deduction' => 'decimal:3', 'customer_deduction' => 'decimal:3', 'shortage_deduction' => 'decimal:3', 'penalty' => 'decimal:3', 'net' => 'decimal:3'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function deductions(): string
    {
        return \App\Support\Money::fromMinor(array_sum(array_map(fn ($k) => \App\Support\Money::toMinor($this->{$k}), ['advance_deduction', 'customer_deduction', 'shortage_deduction', 'penalty'])));
    }
}
