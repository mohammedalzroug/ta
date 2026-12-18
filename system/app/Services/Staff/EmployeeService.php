<?php

namespace App\Services\Staff;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\CustomerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * الموظفون: لكل موظف حسابات فرعية تُنشأ تلقائياً:
 *  مرتبات ومستحقات (تحت 2105) — سلف (تحت 1110) — عجز خزينة (تحت 1111) — وحساب عميل لمشترياته بالآجل.
 */
class EmployeeService
{
    public function __construct(private AccountService $accounts, private CustomerService $customers, private TreasuryService $treasury) {}

    public function create(array $data): Employee
    {
        $this->assertUser($data['user_id'] ?? null);

        return DB::transaction(function () use ($data) {
            $code = Employee::nextCode();
            $name = trim($data['name']);
            $sub = fn (string $parent, string $prefix, string $kind) => $this->accounts->create([
                'parent_id' => Account::bySystemKey($parent)->id, 'name' => "{$prefix} {$name}",
                'system_key' => "employee.{$code}.{$kind}", 'is_system' => true, 'allow_manual' => true,
            ]);
            $customer = $this->customers->create([
                'name' => "{$name} (موظف)", 'phone' => trim((string) ($data['phone'] ?? '')) ?: $code, 'payment_days' => 30,
                'notes' => 'حساب الموظف كعميل — يُخصم من مرتبه',
            ]);
            $employee = Employee::create($this->fields($data) + [
                'code' => $code,
                'payable_account_id' => $sub('salaries_payable', 'مستحقات', 'payable')->id,
                'advance_account_id' => $sub('employee_advances', 'سلف', 'advance')->id,
                'shortage_account_id' => $sub('employee_shortages', 'عجز خزينة', 'shortage')->id,
                'customer_id' => $customer->id,
            ]);
            AuditLog::record('employee.create', "إضافة الموظف {$employee->name}", $employee);

            return $employee;
        });
    }

    public function update(Employee $employee, array $data): Employee
    {
        $this->assertUser($data['user_id'] ?? null, $employee);
        $employee->update($this->fields($data) + (array_key_exists('is_active', $data) ? ['is_active' => (bool) $data['is_active']] : []));
        foreach (['payableAccount' => 'مستحقات', 'advanceAccount' => 'سلف', 'shortageAccount' => 'عجز خزينة'] as $rel => $prefix) {
            $employee->{$rel}->update(['name' => "{$prefix} {$employee->name}"]);
        }
        $employee->customer?->update(['name' => "{$employee->name} (موظف)"]);
        $employee->customer?->account->update(['name' => "{$employee->name} (موظف)"]);
        AuditLog::record('employee.update', "تعديل الموظف {$employee->name}", $employee);

        return $employee;
    }

    /** أرصدة الموظف: المستحق له، السلف، العجز، دينه كعميل (بالوحدات العشرية) */
    public function balances(Employee $employee, ?string $to = null): array
    {
        $b = fn (?Account $a) => $a ? $this->treasury->balance($a, $to)['base'] : 0;

        return [
            'payable' => Money::fromMinor($b($employee->payableAccount)),
            'advances' => Money::fromMinor($b($employee->advanceAccount)),
            'shortages' => Money::fromMinor($b($employee->shortageAccount)),
            'customer' => Money::fromMinor($b($employee->customer?->account)),
        ];
    }

    private function fields(array $data): array
    {
        $rate = (float) ($data['technician_rate'] ?? 0);
        if ($rate < 0 || $rate > 100) {
            throw new AccountingException('نسبة الفني يجب أن تكون بين 0 و 100.');
        }
        if (Money::toMinor($data['base_salary'] ?? 0) < 0) {
            throw new AccountingException('المرتب الأساسي لا يمكن أن يكون سالباً.');
        }

        return [
            'name' => trim($data['name']), 'phone' => $data['phone'] ?? null, 'job_title' => $data['job_title'] ?? null,
            'branch_id' => ($data['branch_id'] ?? null) ?: null, 'user_id' => ($data['user_id'] ?? null) ?: null,
            'base_salary' => Money::normalize($data['base_salary'] ?? 0), 'is_technician' => (bool) ($data['is_technician'] ?? false),
            'technician_rate' => number_format($rate, 2, '.', ''), 'hired_at' => ($data['hired_at'] ?? null) ?: null, 'notes' => $data['notes'] ?? null,
            'advance_installment' => Money::normalize(($data['advance_installment'] ?? 0) ?: 0), 'customer_installment' => Money::normalize(($data['customer_installment'] ?? 0) ?: 0),
            'work_start' => ($data['work_start'] ?? null) ?: null, 'work_end' => ($data['work_end'] ?? null) ?: null,
        ];
    }

    private function assertUser($userId, ?Employee $self = null): void
    {
        if (! $userId) {
            return;
        }
        if (! User::whereKey($userId)->exists()) {
            throw new AccountingException('المستخدم غير موجود.');
        }
        if (Employee::where('user_id', $userId)->when($self, fn ($q) => $q->whereKeyNot($self->id))->exists()) {
            throw new AccountingException('هذا المستخدم مربوط بموظف آخر.');
        }
    }
}
