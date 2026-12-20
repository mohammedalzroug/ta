<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * العُهد النقدية: مبلغ يُسلَّم لشخص لشراء بضاعة أو مصروفات، ثم يُسوّى.
 *  الصرف:   مدين حساب العهدة / دائن الصندوق أو المصرف
 *  التسوية: فاتورة مشتريات «من عهدة» (مدين المخزون / دائن العهدة)، أو مصروف، أو رد الباقي للصندوق.
 * حساب كل عهدة فرعي تحت «العُهد النقدية» في دليل الحسابات، ولا يُصرف منه أكثر من رصيده.
 */
class CustodyService
{
    public function __construct(private AccountService $accounts, private JournalService $journal, private TreasuryService $treasury) {}

    /** حسابات العهد (الفرعية النشطة تحت «العُهد النقدية») */
    public function accounts(?User $user = null): Collection
    {
        $ids = Account::bySystemKey('custodies')->descendantIds(Account::query()->get(['id', 'parent_id']));
        $branchIds = $user?->allowedBranchIds();

        return Account::whereIn('id', $ids)->where('is_group', false)->where('is_active', true)
            ->when($branchIds, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $branchIds)))
            ->orderBy('code')->get();
    }

    public function assertCustody(int|string|null $id, ?User $user = null): Account
    {
        return $this->accounts($user)->firstWhere('id', (int) $id) ?? throw new AccountingException('اختر حساب عهدة صحيحاً.');
    }

    public function balance(Account $account): int
    {
        return $this->treasury->balance($account)['base'];
    }

    /** فتح حساب عهدة لشخص (يُنشأ في دليل الحسابات تحت العُهد النقدية) */
    public function open(string $name, ?int $branchId = null): Account
    {
        $name = trim($name);
        if ($name === '') {
            throw new AccountingException('اكتب اسم صاحب العهدة.');
        }
        $label = "عهدة {$name}";
        if ($this->accounts()->contains(fn ($a) => $a->name === $label)) {
            throw new AccountingException("يوجد حساب «{$label}» بالفعل.");
        }

        return $this->accounts->create(['parent_id' => Account::bySystemKey('custodies')->id, 'name' => $label, 'branch_id' => $branchId, 'allow_manual' => true]);
    }

    /**
     * حركة على العهدة.
     * issue: صرف من صندوق/مصرف إلى العهدة. refund: رد الباقي من العهدة للصندوق. expense: مصروف دُفع من العهدة.
     */
    public function move(string $type, Account $custody, array $data, User $user): JournalEntry
    {
        $amount = Money::toMinor($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException('أدخل مبلغاً أكبر من صفر.');
        }
        $date = Carbon::parse($data['date'] ?? now())->toDateString();
        $notes = trim((string) ($data['notes'] ?? ''));
        $v = Money::fromMinor($amount);
        [$lines, $title] = match ($type) {
            'issue' => (function () use ($data, $user, $custody, $v) {
                $box = $this->treasury->assertMoneyAccount($data['account_id'] ?? null, $user, 'LYD');

                return [[['account_id' => $custody->id, 'debit' => $v], ['account_id' => $box->id, 'credit' => $v]], "صرف عهدة من {$box->name}"];
            })(),
            'refund' => (function () use ($data, $user, $custody, $v) {
                $box = $this->treasury->assertMoneyAccount($data['account_id'] ?? null, $user, 'LYD');

                return [[['account_id' => $box->id, 'debit' => $v], ['account_id' => $custody->id, 'credit' => $v]], "رد باقي العهدة إلى {$box->name}"];
            })(),
            'expense' => (function () use ($data, $custody, $v) {
                $exp = $this->expenseAccounts()->firstWhere('id', (int) ($data['account_id'] ?? 0))
                    ?? throw new AccountingException('اختر حساب المصروف.');

                return [[['account_id' => $exp->id, 'debit' => $v], ['account_id' => $custody->id, 'credit' => $v]], "مصروف من العهدة — {$exp->name}"];
            })(),
            default => throw new AccountingException('نوع حركة غير معروف.'),
        };

        return DB::transaction(function () use ($type, $custody, $lines, $title, $notes, $date, $v) {
            $entry = $this->journal->post([
                'entry_date' => $date, 'description' => "{$custody->name}: {$title}".($notes !== '' ? " — {$notes}" : ''),
                'branch_id' => $custody->branch_id, 'source_type' => 'custody_'.$type, 'source_id' => $custody->id, 'lines' => $lines,
            ]);
            AuditLog::record('custody.'.$type, "{$custody->name}: {$title} {$v}", $entry);

            return $entry;
        });
    }

    /** مصروفات نقدية يُصرف عليها من العهدة: الرواتب والنسب والإهلاك والعجز والتالف وتكلفة المبيعات لها شاشاتها */
    public function expenseAccounts(): Collection
    {
        return Account::where('type', 'expense')->where('is_group', false)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['cogs', 'exp_inventory_shortage', 'exp_inventory_damage', 'exp_inventory_fx_loss',
                'exp_depreciation', 'purchase_return_diff', 'exp_salaries', 'exp_technicians', 'exp_commissions', 'exp_bonuses', 'exp_cash_short', 'exp_card_fees']))
            ->orderByRaw("CASE WHEN system_key = 'exp_misc' THEN 0 ELSE 1 END")->orderBy('code')->get();
    }

    /** حركات حساب العهدة مع الرصيد بعد كل حركة */
    public function statement(Account $custody): Collection
    {
        $bal = 0;

        return JournalLine::with('entry')->where('account_id', $custody->id)
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->orderBy('e.entry_date')->orderBy('e.id')->select('journal_lines.*')->get()
            ->map(function ($l) use (&$bal) {
                $bal += Money::toMinor($l->debit) - Money::toMinor($l->credit);

                return ['line' => $l, 'entry' => $l->entry, 'in' => Money::toMinor($l->debit), 'out' => Money::toMinor($l->credit), 'balance' => $bal];
            });
    }
}
