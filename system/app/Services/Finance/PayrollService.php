<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollLine;
use App\Models\SalesInvoiceService;
use App\Models\ShiftCommission;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Services\Staff\AttendanceService;
use App\Services\Staff\EmployeeService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * كشف المرتبات الشهري.
 *  الترحيل: مدين مصروف المرتبات (الأساسي) + مدين المكافآت / دائن مستحقات الموظف.
 *           العمولات ونصيب الفنيين مستحقة مسبقاً (من إقفال الوردية وفواتير الخدمات) فتظهر في الكشف فقط.
 *           الاستقطاعات: مدين مستحقات الموظف / دائن السلف، حسابه كعميل، عجز الخزينة، وإيراد الجزاءات.
 *  الصرف:   مدين مستحقات الموظف / دائن الصندوق أو المصرف بالصافي.
 */
class PayrollService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury, private EmployeeService $employees) {}

    /**
     * إعداد مسودة الشهر. نسب الاستقطاع من أرصدة السلف والعجز ودين العميل (0..100).
     *
     * @param  array{advance_pct?:mixed, shortage_pct?:mixed, customer_pct?:mixed}  $pcts
     */
    public function draft(string $month, array $pcts, User $user): Payroll
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new AccountingException('الشهر غير صحيح.');
        }
        if (Payroll::where('month', $month)->exists()) {
            throw new AccountingException("كشف شهر {$month} موجود مسبقاً.");
        }
        $end = Carbon::parse("{$month}-01")->endOfMonth()->toDateString();
        $year = $this->journal->assertDateIsOpen($end);
        $pct = fn ($k, $def) => max(0, min(100, (float) ($pcts[$k] ?? $def)));

        return DB::transaction(function () use ($month, $year, $pct, $user) {
            $payroll = Payroll::create(['number' => sprintf('PR-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("payroll.{$year->id}")),
                'month' => $month, 'status' => 'draft', 'created_by' => $user->id]);
            $att = Attendance::enabled() ? app(AttendanceService::class)->monthSummary($month) : [];
            foreach (Employee::active()->orderBy('name')->get() as $e) {
                $b = $this->employees->balances($e);
                $take = fn ($bal, $p) => Money::fromMinor(max(0, (int) round(Money::toMinor($bal) * $p / 100)));
                // القسط الشهري المحدد للموظف يُقدَّم على النسبة، ولا يزيد عن الرصيد
                $installment = fn ($bal, $inst, $p) => Money::toMinor($inst) > 0
                    ? Money::fromMinor(min(max(0, Money::toMinor($bal)), Money::toMinor($inst))) : $take($bal, $p);
                $s = $att[$e->id] ?? null;
                $payroll->lines()->create([
                    'employee_id' => $e->id, 'base_salary' => $e->base_salary,
                    'advance_deduction' => $installment($b['advances'], $e->advance_installment, $pct('advance_pct', 100)),
                    'shortage_deduction' => $take($b['shortages'], $pct('shortage_pct', 100)),
                    'customer_deduction' => $installment($b['customer'], $e->customer_installment, $pct('customer_pct', 0)),
                    'absence_days' => $s['absent'] ?? 0,
                    'overtime_hours' => Attendance::overtimeEnabled() && $s ? round($s['overtime_minutes'] / 60, 2) : 0,
                ]);
            }
            $this->recalc($payroll);
            AuditLog::record('payroll.draft', "إعداد كشف مرتبات {$month}", $payroll);

            return $payroll;
        });
    }

    /** تعديل المسودة: المكافأة والاستقطاعات والجزاءات لكل موظف */
    public function update(Payroll $payroll, array $lines): Payroll
    {
        $this->assertDraft($payroll);
        foreach ($payroll->lines as $line) {
            $in = $lines[$line->id] ?? null;
            if (! $in) {
                continue;
            }
            $vals = [];
            foreach (['base_salary', 'bonus', 'advance_deduction', 'customer_deduction', 'shortage_deduction', 'penalty'] as $k) {
                if (array_key_exists($k, $in)) {
                    $v = Money::toMinor(($in[$k] ?? 0) ?: 0);
                    if ($v < 0) {
                        throw new AccountingException('القيم لا تكون سالبة.');
                    }
                    $vals[$k] = Money::fromMinor($v);
                }
            }
            foreach (['absence_days' => 31, 'overtime_hours' => 400] as $k => $max) {
                if (array_key_exists($k, $in)) {
                    $v = (float) str_replace(',', '.', (string) ($in[$k] ?? 0) ?: '0');
                    if ($v < 0 || $v > $max) {
                        throw new AccountingException($k === 'absence_days' ? 'أيام الغياب بين 0 و 31.' : 'ساعات الإضافي غير صحيحة.');
                    }
                    $vals[$k] = round($v, 2);
                }
            }
            $line->update($vals + ['notes' => $in['notes'] ?? $line->notes]);
        }

        return $this->recalc($payroll);
    }

    public function recalc(Payroll $payroll): Payroll
    {
        $from = $payroll->start()->toDateString();
        $to = $payroll->end()->toDateString();
        $gross = $ded = $net = 0;
        foreach ($payroll->lines()->get() as $line) {
            $commissions = (int) ShiftCommission::where('employee_id', $line->employee_id)
                ->whereHas('shift', fn ($q) => $q->whereDate('close_date', '>=', $from)->whereDate('close_date', '<=', $to))->get()->sum(fn ($c) => Money::toMinor($c->amount));
            // نصيب الفني غير المصروف فقط — ما صُرف نقداً عند البيع لا يُعاد في المرتب
            $shares = (int) SalesInvoiceService::where('employee_id', $line->employee_id)->where('share_paid', false)
                ->whereHas('invoice', fn ($q) => $q->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to))->get()->sum(fn ($s) => Money::toMinor($s->share_amount));
            $base = Money::toMinor($line->base_salary);
            $e = $line->employee;
            $days = max(1, (int) setting('salary_days', '30'));
            // الغياب بأجر اليوم = المرتب ÷ أيام الشهر، والإضافي بأجر الساعة × معامل الإضافي
            $absence = min($base, (int) round($base / $days * (float) $line->absence_days));
            $overtime = Attendance::overtimeEnabled()
                ? (int) round($base / ($days * $e->dailyHours()) * (float) $line->overtime_hours * (float) setting('overtime_rate', '1.5')) : 0;
            $g = $base - $absence + $overtime + Money::toMinor($line->bonus) + $commissions + $shares;
            $d = Money::toMinor($line->deductions());
            $line->update(['absence_deduction' => Money::fromMinor($absence), 'overtime_amount' => Money::fromMinor($overtime),
                'commissions' => Money::fromMinor($commissions), 'technician_shares' => Money::fromMinor($shares),
                'gross' => Money::fromMinor($g), 'net' => Money::fromMinor($g - $d)]);
            $gross += $g;
            $ded += $d;
            $net += $g - $d;
        }
        $payroll->update(['gross' => Money::fromMinor($gross), 'deductions' => Money::fromMinor($ded), 'net' => Money::fromMinor($net)]);

        return $payroll->fresh('lines.employee');
    }

    public function post(Payroll $payroll, User $user): Payroll
    {
        $this->assertDraft($payroll);
        $payroll = $this->recalc($payroll);
        $date = $payroll->end()->toDateString();
        $this->journal->assertDateIsOpen($date);
        $lines = [];
        foreach ($payroll->lines as $l) {
            $e = $l->employee;
            if (Money::toMinor($l->net) < 0) {
                throw new AccountingException("صافي مرتب {$e->name} بالسالب، قلّل الاستقطاعات.");
            }
            $b = $this->employees->balances($e, $date);
            foreach (['advance_deduction' => ['advances', 'السلف'], 'shortage_deduction' => ['shortages', 'عجز الخزينة'], 'customer_deduction' => ['customer', 'دينه كعميل']] as $k => [$bk, $label]) {
                if (Money::toMinor($l->{$k}) > max(0, Money::toMinor($b[$bk]))) {
                    throw new AccountingException("استقطاع {$label} للموظف {$e->name} أكبر من رصيده (".money($b[$bk]).').');
                }
            }
            $memo = "مرتب {$payroll->month} — {$e->name}";
            $earned = Money::toMinor($l->base_salary) - Money::toMinor($l->absence_deduction);
            if ($earned > 0) {
                $lines[] = ['account' => 'exp_salaries', 'debit' => Money::fromMinor($earned), 'memo' => $memo.((float) $l->absence_days ? " (بعد غياب {$l->absence_days} يوم)" : '')];
                $lines[] = ['account_id' => $e->payable_account_id, 'credit' => Money::fromMinor($earned), 'memo' => "المرتب الأساسي {$payroll->month}"];
            }
            if (Money::toMinor($l->overtime_amount) > 0) {
                $lines[] = ['account' => 'exp_salaries', 'debit' => $l->overtime_amount, 'memo' => "إضافي {$l->overtime_hours} ساعة — {$e->name}"];
                $lines[] = ['account_id' => $e->payable_account_id, 'credit' => $l->overtime_amount, 'memo' => "إضافي {$payroll->month}"];
            }
            if (Money::toMinor($l->bonus) > 0) {
                $lines[] = ['account' => 'exp_bonuses', 'debit' => $l->bonus, 'memo' => "مكافأة — {$e->name}"];
                $lines[] = ['account_id' => $e->payable_account_id, 'credit' => $l->bonus, 'memo' => "مكافأة {$payroll->month}"];
            }
            $deductTo = ['advance_deduction' => [$e->advance_account_id, 'استقطاع سلفة'], 'customer_deduction' => [$e->customer?->account_id, 'استقطاع دين مشتريات'],
                'shortage_deduction' => [$e->shortage_account_id, 'استقطاع عجز خزينة'], 'penalty' => ['rev_penalties', 'جزاء']];
            foreach ($deductTo as $k => [$acc, $label]) {
                if (Money::toMinor($l->{$k}) > 0) {
                    $lines[] = ['account_id' => $e->payable_account_id, 'debit' => $l->{$k}, 'memo' => "{$label} — {$payroll->month}"];
                    $lines[] = (is_int($acc) ? ['account_id' => $acc] : ['account' => $acc]) + ['credit' => $l->{$k}, 'memo' => "{$label} — {$e->name}"];
                }
            }
        }

        return DB::transaction(function () use ($payroll, $lines, $date, $user) {
            $entry = $lines ? $this->journal->post(['entry_date' => $date, 'description' => "استحقاق مرتبات شهر {$payroll->month} — {$payroll->number}",
                'reference' => $payroll->number, 'source_type' => 'payroll', 'source_id' => $payroll->id, 'lines' => $lines]) : null;
            $payroll->update(['status' => 'posted', 'journal_entry_id' => $entry?->id, 'posted_at' => now()]);
            AuditLog::record('payroll.post', "ترحيل كشف مرتبات {$payroll->month}", $payroll, ['net' => $payroll->net]);

            return $payroll;
        });
    }

    public function delete(Payroll $payroll): void
    {
        $this->assertDraft($payroll);
        AuditLog::record('payroll.delete', "حذف مسودة مرتبات {$payroll->month}", $payroll);
        $payroll->delete();
    }

    private function assertDraft(Payroll $payroll): void
    {
        if ($payroll->status !== 'draft') {
            throw new AccountingException('الكشف مُرحّل، لا يمكن تعديله. التصحيح يكون بمكافأة أو استقطاع في كشف الشهر التالي.');
        }
    }
}
