<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * مطابقة كشف المصرف: تُعلَّم حركات حساب المصرف الظاهرة في الكشف،
 * فيصبح «الرصيد المطابق» = مجموع الحركات المعلَّمة. الفرق مع رصيد الكشف = حركات لم تُسجَّل بعد
 * (عمولات المصرف، فوائد، إيداعات مباشرة) تُسجل بقيد يدوي أو سند ثم تُعلَّم، أو حركات لم تظهر في الكشف بعد.
 */
class BankReconciliationService
{
    public function __construct(private TreasuryService $treasury) {}

    public function banks(User $user)
    {
        $all = Account::query()->get(['id', 'parent_id']);
        $ids = Account::bySystemKey('banks')->descendantIds($all);

        return $this->treasury->moneyAccounts($user, 'LYD')->whereIn('id', $ids)->values();
    }

    public function start(array $data, User $user): BankReconciliation
    {
        $account = $this->banks($user)->firstWhere('id', (int) ($data['account_id'] ?? 0)) ?? throw new AccountingException('اختر حساب المصرف.');
        if (BankReconciliation::where('account_id', $account->id)->where('status', 'draft')->exists()) {
            throw new AccountingException('توجد مطابقة مفتوحة لهذا المصرف، أكملها أو احذفها أولاً.');
        }
        $date = Carbon::parse($data['statement_date'])->toDateString();
        $last = BankReconciliation::where('account_id', $account->id)->where('status', 'done')->max('statement_date');
        if ($last && $date <= Carbon::parse($last)->toDateString()) {
            throw new AccountingException('تاريخ الكشف يجب أن يكون بعد آخر مطابقة ('.Carbon::parse($last)->toDateString().').');
        }
        $rec = BankReconciliation::create(['account_id' => $account->id, 'statement_date' => $date, 'statement_balance' => Money::normalize($data['statement_balance']),
            'status' => 'draft', 'notes' => $data['notes'] ?? null, 'created_by' => $user->id]);
        AuditLog::record('bank_rec.start', "بدء مطابقة {$account->name} حتى {$date}", $rec);

        return $rec;
    }

    /** الحركات المعروضة: غير المطابقة حتى تاريخ الكشف + المعلَّمة في هذه المطابقة */
    public function lines(BankReconciliation $rec)
    {
        return JournalLine::with('entry')->where('account_id', $rec->account_id)
            ->where(fn ($q) => $q->whereNull('bank_reconciliation_id')->whereDate('entry_date', '<=', $rec->statement_date)->orWhere('bank_reconciliation_id', $rec->id))
            ->orderBy('entry_date')->orderBy('id')->get();
    }

    /** الرصيد المطابق في المطابقات السابقة المكتملة */
    public function previousCleared(BankReconciliation $rec): int
    {
        $row = JournalLine::where('account_id', $rec->account_id)
            ->whereIn('bank_reconciliation_id', BankReconciliation::where('account_id', $rec->account_id)->where('status', 'done')->where('id', '!=', $rec->id)->pluck('id'))
            ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();

        return Money::toMinor($row->d) - Money::toMinor($row->c);
    }

    public function totals(BankReconciliation $rec): array
    {
        $lines = $this->lines($rec);
        $cleared = $this->previousCleared($rec) + $lines->where('bank_reconciliation_id', $rec->id)->sum(fn ($l) => Money::toMinor($l->debit) - Money::toMinor($l->credit));
        $book = $this->treasury->balance($rec->account, $rec->statement_date->toDateString())['base'];
        $stmt = Money::toMinor($rec->statement_balance);

        return ['lines' => $lines, 'prev' => $this->previousCleared($rec), 'cleared' => $cleared, 'book' => $book, 'statement' => $stmt, 'difference' => $stmt - $cleared];
    }

    /** حفظ التعليم: السطور المختارة تُربط بهذه المطابقة */
    public function mark(BankReconciliation $rec, array $lineIds): void
    {
        $this->assertDraft($rec);
        $allowed = $this->lines($rec)->pluck('id')->all();
        $ids = array_values(array_intersect(array_map('intval', $lineIds), $allowed));
        DB::transaction(function () use ($rec, $ids) {
            JournalLine::where('bank_reconciliation_id', $rec->id)->whereNotIn('id', $ids)->update(['bank_reconciliation_id' => null]);
            JournalLine::whereIn('id', $ids)->update(['bank_reconciliation_id' => $rec->id]);
        });
    }

    public function complete(BankReconciliation $rec, User $user): BankReconciliation
    {
        $this->assertDraft($rec);
        $t = $this->totals($rec);
        if ($t['difference'] !== 0) {
            throw new AccountingException('لا يمكن إكمال المطابقة والفرق '.number_format($t['difference'] / 1000, 3).' د.ل. سجّل الحركات الناقصة (عمولات، فوائد...) بقيد أو سند ثم علّمها.');
        }
        $rec->update(['status' => 'done', 'book_balance' => Money::fromMinor($t['book']), 'cleared_balance' => Money::fromMinor($t['cleared']), 'completed_at' => now()]);
        AuditLog::record('bank_rec.complete', "اكتمال مطابقة {$rec->account->name} حتى {$rec->statement_date->toDateString()}", $rec);

        return $rec;
    }

    public function delete(BankReconciliation $rec): void
    {
        $this->assertDraft($rec);
        JournalLine::where('bank_reconciliation_id', $rec->id)->update(['bank_reconciliation_id' => null]);
        $rec->delete();
    }

    private function assertDraft(BankReconciliation $rec): void
    {
        if ($rec->status !== 'draft') {
            throw new AccountingException('المطابقة مكتملة.');
        }
    }
}
