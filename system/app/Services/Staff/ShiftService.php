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
    public function __construct(private JournalService $journal, private TreasuryService $treasury, private \App\Services\Finance\CashBoxService $boxes) {}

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
        // كل كاشير يعمل على خزينته المستقلة (تُنشأ تلقائياً باسمه إن لم تُربط من الإعدادات)
        $box = $cashAccountId && $user->can('shifts.manage')
            ? $this->treasury->assertMoneyAccount($cashAccountId, $user, 'LYD')
            : $this->boxes->boxFor($user);
        // رصيد البداية: ما في الخزينة الآن عدا نقد الورديات السابقة التي سُلّمت ولم تُقفل بعد
        $pending = Shift::where('cash_account_id', $box->id)->where('status', 'submitted')->get()
            ->sum(fn (Shift $s) => $this->expectedCash($s));
        $opening = $this->treasury->balance($box)['base'] - $pending;
        $shift = Shift::create([
            'number' => sprintf('SH-%s-%05d', now()->format('Y'), NumberSequence::next('shift.'.now()->format('Y'))),
            'user_id' => $user->id, 'branch_id' => $branchId, 'cash_account_id' => $box->id, 'status' => 'open', 'opened_at' => now(),
            'opening_cash' => Money::fromMinor($opening),
        ]);
        AuditLog::record('shift.open', "فتح الوردية {$shift->number}", $shift);

        return $shift;
    }

    /**
     * النقد المتوقع في الخزينة لهذه الوردية (بالوحدات الصغرى):
     * رصيد البداية + كل الحركات على الخزينة المنسوبة للوردية (مبيعات، مرتجعات، مصروفات، تصحيحات).
     * الورديات القديمة (قبل الخزائن المستقلة): رصيد الصندوق كاملاً.
     */
    public function expectedCash(Shift $shift): int
    {
        if ($shift->opening_cash === null) {
            return $this->treasury->balance($shift->cashAccount)['base'];
        }
        $row = \App\Models\JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.shift_id', $shift->id)->where('journal_lines.account_id', $shift->cash_account_id)
            ->when($shift->journal_entry_id, fn ($q) => $q->where('e.id', '!=', $shift->journal_entry_id))
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')->first();

        return Money::toMinor($shift->opening_cash) + Money::toMinor($row->d) - Money::toMinor($row->c);
    }

    /** الدولار المتوقع في خزينة الكاشير للوردية (بالوحدات الصغرى للدولار) */
    public function expectedUsd(Shift $shift): int
    {
        if (! $shift->usd_account_id) {
            return 0;
        }
        $row = \App\Models\JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.shift_id', $shift->id)->where('journal_lines.account_id', $shift->usd_account_id)
            ->when($shift->journal_entry_id, fn ($q) => $q->where('e.id', '!=', $shift->journal_entry_id))
            ->selectRaw('COALESCE(SUM(journal_lines.fx_debit),0) d, COALESCE(SUM(journal_lines.fx_credit),0) c')->first();

        return Money::toMinor($shift->opening_usd ?? 0) + Money::toMinor($row->d) - Money::toMinor($row->c);
    }

    /** ربط خزينة دولار الكاشير بورديته عند أول حركة دولار (رصيد البداية = ما فيها عدا دولار الورديات المسلّمة) */
    public function attachUsd(Shift $shift): Account
    {
        if ($shift->usd_account_id) {
            return $shift->usdAccount;
        }
        $box = $this->boxes->usdBoxFor($shift->user);
        $pending = Shift::where('usd_account_id', $box->id)->where('status', 'submitted')->get()->sum(fn (Shift $s) => $this->expectedUsd($s));
        $shift->update(['usd_account_id' => $box->id, 'opening_usd' => Money::fromMinor($this->treasury->balance($box)['fx'] - $pending)]);

        return $box;
    }

    /** الكاشير يسلّم ورديته (والنقد) للمحاسب؛ بيعه التالي يفتح وردية جديدة */
    public function submit(Shift $shift, array $data, User $by): Shift
    {
        if (! $shift->isOpen()) {
            throw new AccountingException('الوردية ليست مفتوحة.');
        }
        if ($shift->user_id !== $by->id && ! $by->can('shifts.manage')) {
            throw new AccountingException('لا يمكنك تسليم وردية موظف آخر.');
        }
        $declared = $data['declared_cash'] ?? null;
        if ($declared !== null && $declared !== '' && (! is_numeric($declared) || (float) $declared < 0)) {
            throw new AccountingException('المبلغ المُسلَّم غير صحيح.');
        }
        $declaredUsd = $data['declared_usd'] ?? null;
        if ($declaredUsd !== null && $declaredUsd !== '' && (! is_numeric($declaredUsd) || (float) $declaredUsd < 0)) {
            throw new AccountingException('مبلغ الدولار المُسلَّم غير صحيح.');
        }
        $shift->update(['status' => 'submitted', 'submitted_at' => now(),
            'declared_cash' => $declared === null || $declared === '' ? null : Money::normalize($declared),
            'declared_usd' => $declaredUsd === null || $declaredUsd === '' ? null : Money::normalize($declaredUsd),
            'summary' => $this->summary($shift), 'notes' => $data['notes'] ?? $shift->notes]);
        AuditLog::record('shift.submit', "تسليم الوردية {$shift->number}", $shift, ['declared' => $shift->declared_cash]);

        return $shift;
    }

    /**
     * تصحيح طريقة الدفع داخل الوردية (مثال: سُجّل نقداً وهو بطاقة).
     * القيد: مدين الطريقة الصحيحة / دائن الطريقة المسجلة — منسوب للوردية.
     */
    public function correctMethod(Shift $shift, array $data, User $by): \App\Models\JournalEntry
    {
        if (! $by->can('shifts.manage')) {
            throw new AccountingException('تصحيح الوردية للمحاسب فقط.');
        }
        if (! $shift->isPending()) {
            throw new AccountingException('الوردية مقفلة، لا يمكن تعديلها.');
        }
        $accounts = ['cash' => $shift->cashAccount, 'card' => Account::bySystemKey('card_clearing'), 'transfer' => Account::bySystemKey('transfer_clearing')];
        $from = $accounts[$data['from'] ?? ''] ?? null;
        $to = $accounts[$data['to'] ?? ''] ?? null;
        if (! $from || ! $to || $data['from'] === $data['to']) {
            throw new AccountingException('اختر الطريقة المسجلة والطريقة الصحيحة (مختلفتين).');
        }
        $amount = Money::toMinor($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException('أدخل مبلغ التصحيح.');
        }
        $label = SalesInvoice::METHODS;
        $note = trim((string) ($data['note'] ?? ''));
        $entry = $this->journal->post([
            'entry_date' => now()->toDateString(),
            'description' => "تصحيح طريقة دفع في الوردية {$shift->number}: من {$label[$data['from']]} إلى {$label[$data['to']]}".($note ? " — {$note}" : ''),
            'reference' => $shift->number, 'branch_id' => $shift->branch_id, 'source_type' => 'shift_adjust', 'source_id' => $shift->id,
            'shift_id' => $shift->id,
            'lines' => [['account' => $to, 'debit' => Money::fromMinor($amount)], ['account' => $from, 'credit' => Money::fromMinor($amount)]],
        ]);
        AuditLog::record('shift.adjust', "تصحيح طريقة دفع في الوردية {$shift->number}", $shift, ['amount' => Money::fromMinor($amount)]);

        return $entry;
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
        $expected = $this->expectedCash($shift);
        $adjust = \App\Models\JournalEntry::where('shift_id', $shift->id)->whereIn('source_type', ['shift_adjust', 'voucher'])
            ->when($shift->journal_entry_id, fn ($q) => $q->where('id', '!=', $shift->journal_entry_id))->get(['id', 'number', 'description', 'total', 'source_type']);
        $cashRefund = (int) $returns->where('refund_account_id', $box->id)->sum(fn ($r) => Money::toMinor($r->total_base));
        $cashReceipts = (int) $receipts->where('account_id', $box->id)->sum(fn ($r) => Money::toMinor($r->received_base));
        $techPaid = (int) $services->where('share_paid', true)->sum(fn ($s) => Money::toMinor($s->share_amount));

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
                'n' => $g->count(), 'total' => Money::fromMinor((int) $g->sum(fn ($s) => Money::toMinor($s->share_amount))),
                'paid' => Money::fromMinor((int) $g->where('share_paid', true)->sum(fn ($s) => Money::toMinor($s->share_amount)))])->values()->all(),
            'items' => $items->map(fn ($r) => ['name' => $r->item?->name, 'qty' => (int) $r->qty, 'total' => Money::fromMinor(Money::toMinor($r->total))])->all(),
            'tech_paid' => Money::fromMinor($techPaid),
            'tech_paid_n' => $services->where('share_paid', true)->count(),
            'box_movement' => Money::fromMinor($cashIn - $cashRefund + $cashReceipts - $techPaid),
            'opening_cash' => $shift->opening_cash !== null ? Money::normalize($shift->opening_cash) : null,
            'expected_cash' => Money::fromMinor($expected),
            'usd_sales' => Money::fromMinor((int) SalesInvoice::whereIn('id', $invoiceIds)->where('currency_code', 'USD')->get()->sum(fn ($i) => Money::toMinor($i->total))),
            'usd_invoices' => SalesInvoice::whereIn('id', $invoiceIds)->where('currency_code', 'USD')->count(),
            // دولار قُبض داخل فواتير بالدينار (دفع مختلط)
            'usd_mixed' => Money::fromMinor((int) SalesPayment::whereIn('sales_invoice_id', $invoiceIds)->where('method', 'usd')->get()->sum(fn ($p) => Money::toMinor($p->fx_amount))),
            'usd_mixed_n' => (int) ($methods['usd']->n ?? 0),
            'opening_usd' => $shift->usd_account_id ? Money::normalize($shift->opening_usd ?? 0) : null,
            'expected_usd' => $shift->usd_account_id ? Money::fromMinor($this->expectedUsd($shift)) : null,
            'adjustments' => $adjust->map(fn ($e) => ['id' => $e->id, 'number' => $e->number, 'description' => $e->description, 'total' => Money::normalize($e->total)])->all(),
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
     * إقفال الوردية (المحاسب): يُدخل النقد الفعلي مقابل المتوقع.
     * الفرق: زيادة → إيراد، عجز → على الموظف أو المصروفات. ثم يُرحَّل النقد (عدا الفكة المتروكة) إلى خزينة الإيرادات.
     *
     * @param  array{counted_cash:mixed, float_left?:mixed, shortage_to?:string|null, notes?:string|null}  $data
     */
    public function close(Shift $shift, array $data, User $by): Shift
    {
        if (! $shift->isPending()) {
            throw new AccountingException('الوردية مقفلة مسبقاً.');
        }
        if (! $by->can('shifts.manage')) {
            throw new AccountingException('إقفال الوردية للمحاسب. سلّم ورديتك من شاشة «ورديتي».');
        }
        $date = now()->toDateString();
        $this->journal->assertDateIsOpen($date);
        $counted = $data['counted_cash'] ?? null;
        if ($counted === null || $counted === '' || ! is_numeric($counted) || Money::toMinor($counted) < 0) {
            throw new AccountingException('أدخل النقد الموجود فعلاً في الصندوق.');
        }
        $counted = Money::toMinor($counted);
        $box = $shift->cashAccount;
        $expected = $this->expectedCash($shift);
        $diff = $counted - $expected;
        $float = Money::toMinor(($data['float_left'] ?? 0) ?: 0);
        if ($float < 0 || $float > $counted) {
            throw new AccountingException('الفكة المتروكة في الخزينة يجب أن تكون بين صفر والنقد الموجود.');
        }
        $safe = $this->boxes->revenueSafe($shift->branch_id);
        $transfer = $safe->id === $box->id ? 0 : $counted - $float;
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
        // الدولار: يُعدّ منفصلاً ويُرحَّل كاملاً إلى خزنة الدولار الرئيسية بمتوسط تكلفته في خزينة الكاشير
        $usd = null;
        if ($shift->usd_account_id) {
            $countedUsd = $data['counted_usd'] ?? null;
            if ($countedUsd === null || $countedUsd === '' || ! is_numeric($countedUsd) || Money::toMinor($countedUsd) < 0) {
                throw new AccountingException('أدخل الدولار الموجود فعلاً في خزينة الكاشير.');
            }
            $usd = ['box' => $shift->usdAccount, 'expected' => $this->expectedUsd($shift), 'counted' => Money::toMinor($countedUsd)];
            $usd['diff'] = $usd['counted'] - $usd['expected'];
            if ($usd['diff'] < 0 && ! $shortageTo) {
                $shortageTo = ($data['shortage_to'] ?? 'employee') === 'expense' ? 'expense' : 'employee';
                if ($shortageTo === 'employee' && ! $employee) {
                    throw new AccountingException('المستخدم غير مربوط بموظف، لا يمكن تحميل عجز الدولار عليه. حمّله على المصروفات.');
                }
            }
        }
        $summary = $this->summary($shift);
        $commissions = $employee ? $this->commissions($shift) : [];

        return DB::transaction(function () use ($shift, $data, $by, $date, $counted, $expected, $diff, $shortageTo, $employee, $box, $summary, $commissions, $float, $safe, $transfer, $usd) {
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
            if ($transfer > 0) {
                $lines[] = ['account' => $safe, 'debit' => Money::fromMinor($transfer), 'memo' => "إيراد الوردية {$shift->number}"];
                $lines[] = ['account' => $box, 'credit' => Money::fromMinor($transfer), 'memo' => 'ترحيل النقد إلى خزينة الإيرادات'];
            }
            $usdOut = ['transferred' => 0, 'diff_base' => 0];
            if ($usd) {
                [$usdLines, $usdOut] = $this->usdCloseLines($shift, $usd, $shortageTo, $employee, $date);
                $lines = array_merge($lines, $usdLines);
            }
            $entry = $lines ? $this->journal->post([
                'entry_date' => $date, 'description' => "إقفال الوردية {$shift->number} — {$shift->user->name}",
                'reference' => $shift->number, 'branch_id' => $shift->branch_id, 'source_type' => 'shift', 'source_id' => $shift->id,
                'shift_id' => $shift->opening_cash !== null ? $shift->id : null, 'lines' => $lines,
            ], ['exact' => true]) : null;
            $shift->update([
                'status' => 'closed', 'closed_at' => now(), 'close_date' => $date, 'expected_cash' => Money::fromMinor($expected),
                'counted_cash' => Money::fromMinor($counted), 'difference' => Money::fromMinor($diff), 'shortage_to' => $shortageTo,
                'commission' => Money::fromMinor($commission), 'summary' => $summary, 'notes' => $data['notes'] ?? null,
                'journal_entry_id' => $entry?->id, 'closed_by' => $by->id,
                'transferred' => Money::fromMinor($transfer), 'float_left' => Money::fromMinor($float), 'revenue_account_id' => $transfer > 0 ? $safe->id : null,
            ] + ($usd ? ['expected_usd' => Money::fromMinor($usd['expected']), 'counted_usd' => Money::fromMinor($usd['counted']),
                'difference_usd' => Money::fromMinor($usd['diff']), 'transferred_usd' => Money::fromMinor($usdOut['transferred']),
                'difference_usd_base' => Money::fromMinor($usdOut['diff_base'])] : []));
            // الفكة المتروكة تعود للكاشير في ورديته الحالية إن كان قد بدأ وردية جديدة
            if ($float > 0 && ($next = Shift::where('cash_account_id', $box->id)->where('status', 'open')->where('id', '>', $shift->id)->whereNotNull('opening_cash')->first())) {
                $next->update(['opening_cash' => Money::fromMinor(Money::toMinor($next->opening_cash) + $float)]);
            }
            AuditLog::record('shift.close', "إقفال الوردية {$shift->number}", $shift, ['difference' => $shift->difference, 'commission' => $shift->commission]);

            return $shift;
        });
    }

    /**
     * سطور الدولار في قيد الإقفال. العجز يُقيَّم بمتوسط تكلفة الدولار في خزينة الكاشير، والزيادة بسعر اليوم،
     * ثم يُنقل الدولار المعدود كاملاً إلى خزنة الدولار الرئيسية بنفس متوسط التكلفة.
     *
     * @return array{0:list<array>, 1:array{transferred:int, diff_base:int}}
     */
    private function usdCloseLines(Shift $shift, array $usd, ?string $shortageTo, ?Employee $employee, string $date): array
    {
        $box = $usd['box'];
        $bal = $this->treasury->balance($box);
        $fx = $bal['fx'];
        $base = $bal['base'];
        $lines = [];
        $diffBase = 0;
        $rate = fn (int $b, int $f) => \App\Services\Purchasing\TreasuryService::rateOf($b, $f);
        if ($usd['diff'] < 0) {
            $short = -$usd['diff'];
            $diffBase = $short >= $fx ? $base : (int) round($base * $short / max(1, $fx));
            $lines[] = $shortageTo === 'employee'
                ? ['account_id' => $employee->shortage_account_id, 'debit' => Money::fromMinor($diffBase), 'memo' => "عجز دولار {$shift->number}: ".Money::fromMinor($short).'$']
                : ['account' => 'exp_cash_short', 'debit' => Money::fromMinor($diffBase), 'memo' => "عجز دولار {$shift->number}: ".Money::fromMinor($short).'$'];
            $lines[] = ['account' => $box, 'credit' => Money::fromMinor($diffBase), 'fx_credit' => Money::fromMinor($short), 'fx_rate' => $rate($diffBase, $short), 'memo' => 'عجز دولار عند الجرد'];
            $fx -= $short;
            $base -= $diffBase;
        } elseif ($usd['diff'] > 0) {
            $over = $usd['diff'];
            $dayRate = \App\Models\ExchangeRate::rateFor('USD', $date) ?: ($fx > 0 ? $rate($base, $fx) : null);
            if (! $dayRate) {
                throw new AccountingException('لا يوجد سعر صرف للدولار اليوم لتقييم زيادة الدولار. أدخل سعر اليوم أولاً.');
            }
            $diffBase = Money::toMinor(Money::multiply(Money::fromMinor($over), $dayRate));
            $lines[] = ['account' => $box, 'debit' => Money::fromMinor($diffBase), 'fx_debit' => Money::fromMinor($over), 'fx_rate' => $dayRate, 'memo' => 'زيادة دولار عند الجرد'];
            $lines[] = ['account' => 'rev_cash_over', 'credit' => Money::fromMinor($diffBase), 'memo' => "زيادة دولار {$shift->number}: ".Money::fromMinor($over).'$'];
            $fx += $over;
            $base += $diffBase;
            $diffBase = -$diffBase;
        }
        $t = $usd['counted'];
        if ($t > 0) {
            $tBase = $t >= $fx ? $base : (int) round($base * $t / max(1, $fx));
            $main = Account::bySystemKey('usd_safe');
            $lines[] = ['account' => $main, 'debit' => Money::fromMinor($tBase), 'fx_debit' => Money::fromMinor($t), 'fx_rate' => $rate($tBase, $t), 'memo' => "دولار الوردية {$shift->number}"];
            $lines[] = ['account' => $box, 'credit' => Money::fromMinor($tBase), 'fx_credit' => Money::fromMinor($t), 'fx_rate' => $rate($tBase, $t), 'memo' => 'ترحيل الدولار إلى الخزنة الرئيسية'];
        }

        return [$lines, ['transferred' => $t, 'diff_base' => $diffBase]];
    }
}
