<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * سندات الخزينة:
 *  صرف:   مدين الحساب المقابل (مصروف غالباً) / دائن الصندوق أو المصرف أو خزنة الدولار.
 *  قبض:   مدين الصندوق / دائن الحساب المقابل (إيراد أو غيره).
 *  تحويل: مدين الصندوق المحوَّل إليه / دائن المحوَّل منه (نفس العملة؛ الدولار بمتوسط تكلفته).
 *  سلفة:  مدين سلف الموظف / دائن الصندوق.
 *  مرتب:  مدين حساب المرتب المستحق للموظف / دائن الصندوق (بحد رصيده المستحق).
 *  تحويل من شركة خدمات الدفع إلى المصرف: صافي البطاقات بعد العمولة عند إيداعه في المصرف.
 * الصرف من الدولار بمتوسط تكلفته في الخزنة؛ القبض بالدولار بسعر يوم القبض.
 */
class VoucherService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    /**
     * @param array{type:string, voucher_date?:string, money_account_id:int, counter_account_id?:int|null, employee_id?:int|null,
     *   amount:mixed, fx_rate?:mixed, party?:string|null, notes?:string|null} $data
     */
    public function post(array $data, User $user): Voucher
    {
        $type = $data['type'] ?? '';
        if (! isset(Voucher::TYPES[$type])) {
            throw new AccountingException('نوع سند غير معروف.');
        }
        if (! $user->can(Voucher::TYPES[$type][2])) {
            throw new AccountingException('ليست لديك صلاحية '.Voucher::TYPES[$type][0].'.');
        }
        $date = Carbon::parse($data['voucher_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $processor = Account::bySystemKey('card_processor');
        $fromProcessor = $type === 'transfer' && $processor && (int) ($data['money_account_id'] ?? 0) === $processor->id;
        // سند على وردية (المحاسب يسجّل مصروفاً دُفع من خزينة الكاشير أثناء الوردية)
        $shift = null;
        if (! empty($data['shift_id'])) {
            $shift = \App\Models\Shift::find($data['shift_id']);
            if (! $shift || ! $shift->isPending() || ! $user->can('shifts.manage')) {
                throw new AccountingException('الوردية غير موجودة أو مقفلة، أو ليست لديك صلاحية تعديل الورديات.');
            }
            $data['money_account_id'] = $shift->cash_account_id;
        }
        $money = $fromProcessor ? $processor : ($shift ? $shift->cashAccount : $this->moneyAccount($data['money_account_id'] ?? null, $user));
        $usd = $money->isForeign();
        $amount = Money::toMinor($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException('أدخل المبلغ.');
        }

        $employee = null;
        $counter = match ($type) {
            'transfer' => $this->moneyAccount($data['counter_account_id'] ?? null, $user),
            'advance' => ($employee = Employee::active()->find($data['employee_id'] ?? 0) ?? throw new AccountingException('اختر الموظف.'))->advanceAccount,
            'salary' => ($employee = Employee::find($data['employee_id'] ?? 0) ?? throw new AccountingException('اختر الموظف.'))->payableAccount,
            default => $this->counterAccount($data['counter_account_id'] ?? null),
        };
        if ($counter->id === $money->id) {
            throw new AccountingException('الحساب المقابل هو نفس الصندوق.');
        }
        if ($type === 'transfer' && $counter->isForeign() !== $usd) {
            throw new AccountingException('التحويل بين حسابين بنفس العملة فقط. لشراء الدولار استخدم شاشة خزنة الدولار.');
        }
        if (in_array($type, ['advance', 'salary'], true) && $usd) {
            throw new AccountingException('السلف والمرتبات تُصرف بالدينار.');
        }
        if ($type === 'salary') {
            $due = $this->treasury->balance($counter)['base'];
            if ($amount > $due) {
                throw new AccountingException(sprintf('المرتب المستحق لـ %s هو %s د.ل فقط.', $employee->name, number_format(max(0, $due) / 1000, 3)));
            }
        }
        if ($fromProcessor) {
            if ($counter->id === $processor->id || $usd) {
                throw new AccountingException('حوّل صافي البطاقات إلى حساب المصرف.');
            }
            $avail = $this->treasury->balance($processor)['base'];
            if ($amount > $avail) {
                throw new AccountingException(sprintf('رصيد %s هو %s د.ل فقط (الصافي المؤكد من تسويات البطاقات).', $processor->name, number_format(max(0, $avail) / 1000, 3)));
            }
        }

        // القيمة بالدينار
        $rate = '1';
        $base = $amount;
        $out = in_array($type, ['payment', 'transfer', 'advance', 'salary'], true);
        if ($usd) {
            if ($out) {
                $base = $this->treasury->safeOutBase($money, $amount);
            } else {
                $rate = ($data['fx_rate'] ?? null) ?: ExchangeRate::rateFor('USD', $date);
                if (! $rate || (float) $rate <= 0) {
                    throw new AccountingException("لا يوجد سعر صرف للدولار بتاريخ {$date}، أدخله.");
                }
                $base = Money::toMinor(Money::multiply(Money::fromMinor($amount), $rate));
            }
            $rate = TreasuryService::rateOf($base, $amount);
        }

        return DB::transaction(function () use ($type, $data, $date, $year, $money, $counter, $employee, $usd, $amount, $base, $rate, $out, $user, $shift) {
            $v = Voucher::create([
                'number' => sprintf('%s-%s-%05d', Voucher::TYPES[$type][1], $year->start_date->format('Y'), NumberSequence::next("voucher.{$type}.{$year->id}")),
                'type' => $type, 'voucher_date' => $date, 'money_account_id' => $money->id, 'counter_account_id' => $counter->id, 'employee_id' => $employee?->id,
                'currency_code' => $usd ? 'USD' : 'LYD', 'amount' => Money::fromMinor($amount), 'fx_rate' => $rate, 'amount_base' => Money::fromMinor($base),
                'party' => trim((string) ($data['party'] ?? '')) ?: $employee?->name, 'branch_id' => $money->branch_id ?? $counter->branch_id ?? $user->branch_id,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $fx = $usd ? ['fx_rate' => $rate] : [];
            $moneyLine = ['account' => $money, ($out ? 'credit' : 'debit') => Money::fromMinor($base)] + ($usd ? [($out ? 'fx_credit' : 'fx_debit') => Money::fromMinor($amount)] + $fx : []);
            $counterLine = ['account' => $counter, ($out ? 'debit' : 'credit') => Money::fromMinor($base)]
                + ($type === 'transfer' && $usd ? [($out ? 'fx_debit' : 'fx_credit') => Money::fromMinor($amount)] + $fx : []);
            $desc = $v->typeLabel()." {$v->number}".($v->party ? " — {$v->party}" : '').($v->notes ? " — {$v->notes}" : '');
            $entry = $this->journal->post([
                'entry_date' => $date, 'description' => $desc, 'reference' => $v->number, 'branch_id' => $v->branch_id,
                'source_type' => 'voucher', 'source_id' => $v->id, 'shift_id' => $shift?->opening_cash !== null ? $shift->id : null, 'lines' => $out ? [$counterLine, $moneyLine] : [$moneyLine, $counterLine],
            ], ['exact' => true]);
            $v->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('voucher.'.$type, $desc, $v, ['amount' => $v->amount, 'currency' => $v->currency_code]);

            return $v;
        });
    }

    /** الصناديق والمصارف وخزائن الدولار ضمن صلاحيات المستخدم */
    public function moneyAccounts(User $user)
    {
        return $this->treasury->moneyAccounts($user, 'LYD')->concat($user->can('currency.exchange') ? $this->treasury->moneyAccounts($user, 'USD') : collect());
    }

    private function moneyAccount($id, User $user): Account
    {
        return $this->moneyAccounts($user)->firstWhere('id', (int) $id) ?? throw new AccountingException('اختر الصندوق أو المصرف ضمن صلاحياتك.');
    }

    /** الحساب المقابل: حساب حركة نشط يقبل القيود اليدوية وبالدينار */
    private function counterAccount($id): Account
    {
        $a = Account::find($id) ?? throw new AccountingException('اختر الحساب المقابل.');
        if ($a->is_group || ! $a->is_active) {
            throw new AccountingException("الحساب {$a->fullName()} تجميعي أو موقوف.");
        }
        if (! $a->allow_manual) {
            throw new AccountingException("الحساب {$a->fullName()} لا يقبل الحركة اليدوية، استخدم شاشته الخاصة.");
        }
        if ($a->isForeign()) {
            throw new AccountingException("الحساب {$a->fullName()} بالدولار، استخدم شاشة سداد الموردين أو القبض من العملاء.");
        }

        return $a;
    }

    /** حسابات المصروفات والحسابات المقابلة المقترحة في السندات */
    public static function counterOptions(string $type)
    {
        $root = $type === 'receipt' ? ['revenue', 'liability', 'equity', 'asset'] : ['expense', 'asset', 'liability', 'equity'];

        return Account::where('is_group', false)->where('is_active', true)->where('allow_manual', true)->where(fn ($q) => $q->whereNull('currency_code')->orWhere('currency_code', 'LYD'))
            ->whereIn('type', $root)->orderByRaw('CASE type '.collect($root)->map(fn ($t, $i) => "WHEN '{$t}' THEN {$i}")->join(' ').' END')->orderBy('code')->get();
    }
}
