<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    use \App\Models\Concerns\HasAttachments;

    /** [النوع => [الاسم, بادئة الرقم, الصلاحية]] */
    public const TYPES = [
        'payment' => ['سند صرف', 'PV', 'vouchers.payment'],
        'receipt' => ['سند قبض', 'RV', 'vouchers.receipt'],
        'transfer' => ['تحويل بين الصناديق', 'TV', 'vouchers.transfer'],
        'advance' => ['سلفة موظف', 'AV', 'payroll.advances'],
        'salary' => ['صرف مرتب', 'SV', 'payroll.pay'],
    ];

    protected $fillable = [
        'number', 'type', 'voucher_date', 'money_account_id', 'counter_account_id', 'employee_id', 'currency_code', 'amount', 'fx_rate',
        'amount_base', 'party', 'branch_id', 'notes', 'journal_entry_id', 'created_by',
    ];

    protected $casts = ['voucher_date' => 'date', 'amount' => 'decimal:3', 'fx_rate' => 'decimal:4', 'amount_base' => 'decimal:3'];

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'money_account_id');
    }

    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'counter_account_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }
}
