<?php

namespace App\Services\Staff;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CommissionRule;
use App\Models\CustomerReceipt;
use App\Models\Employee;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesInvoiceService;
use App\Models\SalesPayment;
use App\Models\SalesReturn;
use App\Models\SalesReturnLine;
use App\Models\Shift;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * الورديات: تُفتح تلقائياً مع أول فاتورة للموظف، وتُقفل بجرد الصندوق.
 * عند الإقفال:
 *  - عمولة البيع اليومية: مدين مصروف العمولات / دائن مستحقات الموظف.
 *  - زيادة الصندوق: مدين الصندوق / دائن إيراد زيادة خزينة.
 *  - عجز الصندوق: مدين عجز خزينة الموظف (أو مصروف عجز خزينة بقرار المدير) / دائن الصندوق.
 */
class ShiftService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    public function ensureOpen(User $user, int $branchId): Shift
    {
        return Shift::openFor($user) ?? $this->open($user, $branchId);
    }

    public function open(User $user, ?int $branchId = null, ?int $cashAccountId = null): Shift
    {
        if ($existing = Shift::openFor($user)) {
            return $existing;
        }
        $branchId = $branchId ?: $user->branch_id ?: \App\Models\Branch::value('id');
        $box = $cashAccountId
            ? $this->treasury->assertMoneyAccount($cashAccountId, $user, 'LYD')
            : (Account::where('system_key', "cash_lyd.branch.{$branchId}")->first() ?? $this->treasury->moneyAccounts($user, 'LYD')->first());
        if (! $box) {
            throw new AccountingException('لا يوجد صندوق للوردية.');
        }
        $shift = Shift::create([
            'number' => sprintf('SH-%s-%05d', now()->format('Y'), NumberSequence::next('shift.'.now()->format('Y'))),
            'user_id' => $user->id, 'branch_id' => $branchId, 'cash_account_id' => $box->id, 'status' => 'open', 'opened_at' => now(),
        ]);
        AuditLog::record('shift.open', "فتح الوردية {$shift->number}", $shift);

        return $shift;
    }

    /** ملخص الوردية: المبيعات حسب طريقة الدفع، المرتجعات، القبض، الخدمات، الأصناف، العمولات، والنقد المتوقع */
    public function summary(Shift $shift): array
    {
        $invoiceIds = SalesInvoice::where('shift_id', $shift->id)->pluck('id');
        $methods = SalesPayment::whereIn('sales_invoice_id', $invoiceIds)
            ->selectRaw('method, SUM(amount_base) total, COUNT(*) n')->groupBy('method')->get()->keyBy('method');
        $returns = SalesReturn::where('shift_id', $shift->id)->get();
        $receipts = CustomerReceipt::where('shift_id', $shift->id)->get();
        $services = SalesInvoiceService::with('employee')->whereIn('sales_invoice_id', $invoiceIds)->get();
        $items = SalesInvoiceLine::with('item')->whereIn('sales_invoice_id', $invoiceIds)
            ->selectRaw('item_id, SUM(qty) qty, SUM(line_base) total')->groupBy('item_id')->orderByDesc('total')->get();
        $box = $shift->cashAccount;
        $cashIn = (int) SalesPayment::whereIn('sales_invoice_id', $invoiceIds)->where('account_id', $box->id)->get()->sum(fn ($p) => Money::toMinor($p->amount_base));
        $cashRefund = (int) $returns->where('refund_account_id', $box->id)->sum(fn ($r) => Money::toMinor($r->total_base));
        $cashReceipts = (int) $receipts->where('account_id', $box->id)->sum(fn ($r) => Money::toMinor($r->received_base));

        return [
            'invoices' => $invoiceIds->count(),
            'sales_total' => Money::fromMinor((int) SalesInvoice::whereIn('id', $invoiceIds)->get()->sum(fn ($i) => Money::toMinor($i->total_base))),
            'discount' => Money::fromMinor((int) SalesInvoice::whereIn('id', $invoiceIds)->get()->sum(fn ($i) => Money::toMinor($i->discount))),
            'methods' => collect(SalesInvoice::METHODS)->map(fn ($label, $m) => ['label' => $label, 'n' => (int) ($methods[$m]->n ?? 0),
                'total' => Money::fromMinor(Money::toMinor($methods[$m]->total ?? 0))])->all(),
            'returns_n' => $returns->count(),
            'returns_total' => Money::fromMinor((int) $returns->sum(fn ($r) => Money::toMinor($r->total_base))),
            'receipts_n' => $receipts->count(),
            'receipts_total' => Money::fromMinor((int) $receipts->sum(fn ($r) => Money::toMinor($r->received_base))),
            'services' => $services->groupBy('service_type')->map(fn ($g, $t) => ['label' => SalesInvoiceService::TYPES[$t][0], 'n' => $g->count(),
                'total' => Money::fromMinor((int) $g->sum(fn ($s) => Money::toMinor($s->net_total)))])->values()->all(),
            'tech_shares' => $services->where('share_amount', '>', 0)->groupBy('employee_id')->map(fn ($g) => ['name' => $g->first()->employee?->name,
                'n' => $g->count(), 'total' => Money::fromMinor((int) $g->sum(fn ($s) => Money::toMinor($s->share_amount)))])->values()->all(),
            'items' => $items->map(fn ($r) => ['name' => $r->item?->name, 'qty' => (int) $r->qty, 'total' => Money::fromMinor(Money::toMinor($r->total))])->all(),
            'box_movement' => Money::fromMinor($cashIn - $cashRefund + $cashReceipts),
            'expected_cash' => Money::fromMinor($this->treasury->balance($box)['base']),
            'commissions' => array_map(fn ($c) => ['rule' => $c['rule']->name, 'sales' => Money::fromMinor($c['sales']),
                'target' => $c['rule']->daily_target, 'rate' => $c['rule']->rate, 'amount' => Money::fromMinor($c['amount'])], $this->commissions($shift)),
        ];
    }

    /**
     * عمولة اليوم لكل قاعدة: صافي مبيعات أقسام القاعدة في الوردية (بعد المرتجعات).
     * عند بلوغ الهدف: النسبة على الكل (all) أو على الزيادة فقط (excess).
     *
     * @return list<array{rule:CommissionRule, sales:int, amount:int}>
     */
    public function commissions(Shift $shift): array
    {
        $out = [];
        foreach (CommissionRule::where('is_active', true)->get() as $rule) {
            $cats = $rule->category_ids ?? [];
            if (! $cats) {
                continue;
            }
            $sold = SalesInvoiceLine::whereHas('invoice', fn ($q) => $q->where('shift_id', $shift->id))
                ->whereHas('item', fn ($q) => $q->whereIn('category_id', $cats))->get()->sum(fn ($l) => Money::toMinor($l->line_base));
            $returned = SalesReturnLine::whereHas('salesReturn', fn ($q) => $q->where('shift_id', $shift->id))
                ->whereHas('item', fn ($q) => $q->whereIn('category_id', $cats))->get()->sum(fn ($l) => Money::toMinor($l->line_base));
            $net = (int) ($sold - $returned);
            $target = Money::toMinor($rule->daily_target);
            $amount = 0;
            if ($net > 0 && $net >= $target) {
                $basis = $rule->basis === 'excess' ? $net - $target : $net;
                $amount = (int) round($basis * (float) $rule->rate / 100);
            }
            $out[] = ['rule' => $rule, 'sales' => $net, 'amount' => $amount];
        }

        return $out;
    }

    /**
     * @param  array{counted_cash:mixed, shortage_to?:string|null, notes?:string|null}  $data
     */
    public function close(Shift $shift, array $data, User $by): Shift
    {
        if (! $shift->isOpen()) {
            throw new AccountingException('الوردية مقفلة مسبقاً.');
        }
        if ($shift->user_id !== $by->id && ! $by->can('shifts.manage')) {
            throw new AccountingException('لا يمكنك إقفال وردية موظف آخر.');
        }
        $date = now()->toDateString();
        $this->journal->assertDateIsOpen($date);
        $counted = $data['counted_cash'] ?? null;
        if ($counted === null || $counted === '' || ! is_numeric($counted) || Money::toMinor($counted) < 0) {
            throw new AccountingException('أدخل النقد الموجود فعلاً في الصندوق.');
        }
        $counted = Money::toMinor($counted);
        $box = $shift->cashAccount;
        $expected = $this->treasury->balance($box)['base'];
        $diff = $counted - $expected;
        $employee = Employee::forUser($shift->user);
        $shortageTo = null;
        if ($diff < 0) {
            $shortageTo = ($data['shortage_to'] ?? 'employee') === 'expense' ? 'expense' : 'employee';
            if ($shortageTo === 'expense' && ! $by->can('shifts.manage')) {
                throw new AccountingException('تحميل العجز على المصروفات يحتاج موافقة المدير.');
            }
            if ($shortageTo === 'employee' && ! $employee) {
                throw new AccountingException('المستخدم غير مربوط بموظف، لا يمكن تحميل العجز عليه. اربطه من شاشة الموظفين أو حمّل العجز على المصروفات (المدير).');
            }
        }
        $summary = $this->summary($shift);
        $commissions = $employee ? $this->commissions($shift) : [];

        return DB::transaction(function () use ($shift, $data, $by, $date, $counted, $expected, $diff, $shortageTo, $employee, $box, $summary, $commissions) {
            $lines = [];
            $commission = 0;
            foreach ($commissions as $c) {
                if ($c['amount'] <= 0) {
                    continue;
                }
                $commission += $c['amount'];
                $shift->commissions()->create(['commission_rule_id' => $c['rule']->id, 'employee_id' => $employee->id, 'sales' => Money::fromMinor($c['sales']),
                    'target' => $c['rule']->daily_target, 'rate' => $c['rule']->rate, 'amount' => Money::fromMinor($c['amount'])]);
            }
            if ($commission > 0) {
                $lines[] = ['account' => 'exp_commissions', 'debit' => Money::fromMinor($commission), 'memo' => "عمولة بيع {$employee->name}"];
                $lines[] = ['account_id' => $employee->payable_account_id, 'credit' => Money::fromMinor($commission), 'memo' => 'عمولة بيع يومية'];
            }
            if ($diff > 0) {
                $lines[] = ['account' => $box, 'debit' => Money::fromMinor($diff), 'memo' => 'زيادة صندوق عند الجرد'];
                $lines[] = ['account' => 'rev_cash_over', 'credit' => Money::fromMinor($diff)];
            } elseif ($diff < 0) {
                $lines[] = $shortageTo === 'employee'
                    ? ['account_id' => $employee->shortage_account_id, 'debit' => Money::fromMinor(-$diff), 'memo' => "عجز وردية {$shift->number}"]
                    : ['account' => 'exp_cash_short', 'debit' => Money::fromMinor(-$diff), 'memo' => "عجز وردية {$shift->number}"];
                $lines[] = ['account' => $box, 'credit' => Money::fromMinor(-$diff), 'memo' => 'عجز صندوق عند الجرد'];
            }
            $entry = $lines ? $this->journal->post([
                'entry_date' => $date, 'description' => "إقفال الوردية {$shift->number} — {$shift->user->name}",
                'reference' => $shift->number, 'branch_id' => $shift->branch_id, 'source_type' => 'shift', 'source_id' => $shift->id, 'lines' => $lines,
            ]) : null;
            $shift->update([
                'status' => 'closed', 'closed_at' => now(), 'close_date' => $date, 'expected_cash' => Money::fromMinor($expected),
                'counted_cash' => Money::fromMinor($counted), 'difference' => Money::fromMinor($diff), 'shortage_to' => $shortageTo,
                'commission' => Money::fromMinor($commission), 'summary' => $summary, 'notes' => $data['notes'] ?? null,
                'journal_entry_id' => $entry?->id, 'closed_by' => $by->id,
            ]);
            AuditLog::record('shift.close', "إقفال الوردية {$shift->number}", $shift, ['difference' => $shift->difference, 'commission' => $shift->commission]);

            return $shift;
        });
    }
}
