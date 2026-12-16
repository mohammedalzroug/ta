<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /**
     * دفتر الأستاذ لحساب (يشمل الحسابات الفرعية تحته إن كان تجميعياً)
     *
     * @param  int[]|null  $branchIds
     */
    public function ledger(Account $account, string $from, string $to, ?array $branchIds = null): array
    {
        $ids = $account->descendantIds();
        $debitNature = $account->isDebitNature();
        $showFx = $account->isForeign();

        $opening = $this->scope($ids, $branchIds)
            ->whereDate('entry_date', '<', $from)
            ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c, COALESCE(SUM(fx_debit),0) fd, COALESCE(SUM(fx_credit),0) fc')
            ->first();

        $balance = $this->signed($opening->d, $opening->c, $debitNature);
        $fxBalance = $this->signed($opening->fd, $opening->fc, $debitNature);
        $openingBalance = $balance;
        $openingFx = $fxBalance;

        $lines = $this->scope($ids, $branchIds)
            ->with(['entry:id,number,description,source_type,status', 'account:id,code,name', 'branch:id,name'])
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->orderBy('entry_date')->orderBy('journal_entry_id')->orderBy('line_no')
            ->get();

        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;
        foreach ($lines as $line) {
            $balance += $this->signed($line->debit, $line->credit, $debitNature);
            $fxBalance += $this->signed($line->fx_debit, $line->fx_credit, $debitNature);
            $totalDebit += Money::toMinor($line->debit);
            $totalCredit += Money::toMinor($line->credit);
            $rows[] = ['line' => $line, 'balance' => Money::fromMinor($balance), 'fx_balance' => Money::fromMinor($fxBalance)];
        }

        return [
            'account' => $account,
            'show_fx' => $showFx,
            'opening' => Money::fromMinor($openingBalance),
            'opening_fx' => Money::fromMinor($openingFx),
            'rows' => $rows,
            'total_debit' => Money::fromMinor($totalDebit),
            'total_credit' => Money::fromMinor($totalCredit),
            'closing' => Money::fromMinor($balance),
            'closing_fx' => Money::fromMinor($fxBalance),
        ];
    }

    /** رصيد حساب حتى تاريخ معين حسب طبيعته (موجب = في اتجاه طبيعته) */
    public function balance(Account $account, ?string $to = null, ?array $branchIds = null): string
    {
        $q = $this->scope($account->descendantIds(), $branchIds);
        if ($to) {
            $q->whereDate('entry_date', '<=', $to);
        }
        $row = $q->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();

        return Money::fromMinor($this->signed($row->d, $row->c, $account->isDebitNature()));
    }

    /**
     * ميزان المراجعة: لكل حساب الرصيد الافتتاحي وحركة الفترة والرصيد الختامي.
     * الحسابات التجميعية تجمع أرصدة ما تحتها.
     */
    public function trialBalance(string $from, string $to, ?array $branchIds = null, int $maxLevel = 99, bool $hideZero = true): array
    {
        $accounts = Account::query()->orderBy('code')->get();
        $byId = $accounts->keyBy('id');

        $sums = function ($callback) use ($branchIds) {
            $q = JournalLine::query()->select('account_id', DB::raw('SUM(debit) d'), DB::raw('SUM(credit) c'))->groupBy('account_id');
            if ($branchIds !== null) {
                $q->whereIn('branch_id', $branchIds);
            }
            $callback($q);

            return $q->get()->keyBy('account_id');
        };
        $openingSums = $sums(fn ($q) => $q->whereDate('entry_date', '<', $from));
        $periodSums = $sums(fn ($q) => $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to));

        // تجميع القيم بالوحدات الصغرى لكل حساب ولكل أصوله
        $values = [];
        foreach ($accounts as $a) {
            $values[$a->id] = ['open' => 0, 'pd' => 0, 'pc' => 0];
        }
        $add = function (int $accountId, string $key, int $amount) use (&$values, $byId) {
            $id = $accountId;
            while ($id !== null && isset($values[$id])) {
                $values[$id][$key] += $amount;
                $id = $byId[$id]->parent_id;
            }
        };
        foreach ($openingSums as $id => $s) {
            $add($id, 'open', Money::toMinor($s->d) - Money::toMinor($s->c));
        }
        foreach ($periodSums as $id => $s) {
            $add($id, 'pd', Money::toMinor($s->d));
            $add($id, 'pc', Money::toMinor($s->c));
        }

        $rows = [];
        $totals = ['open_d' => 0, 'open_c' => 0, 'pd' => 0, 'pc' => 0, 'close_d' => 0, 'close_c' => 0];
        foreach ($accounts as $a) {
            $v = $values[$a->id];
            $close = $v['open'] + $v['pd'] - $v['pc'];
            $isZero = $v['open'] === 0 && $v['pd'] === 0 && $v['pc'] === 0;

            // المجاميع من الحسابات الفرعية فقط حتى لا يتكرر المبلغ
            if (! $a->is_group) {
                $totals['open_d'] += max($v['open'], 0);
                $totals['open_c'] += max(-$v['open'], 0);
                $totals['pd'] += $v['pd'];
                $totals['pc'] += $v['pc'];
                $totals['close_d'] += max($close, 0);
                $totals['close_c'] += max(-$close, 0);
            }

            if ($a->level > $maxLevel || ($hideZero && $isZero)) {
                continue;
            }
            // عند تحديد مستوى: الحساب التجميعي الأدنى يُعرض كمجموع
            $rows[] = [
                'account' => $a,
                'is_summary' => $a->is_group,
                'open_d' => Money::fromMinor(max($v['open'], 0)),
                'open_c' => Money::fromMinor(max(-$v['open'], 0)),
                'pd' => Money::fromMinor($v['pd']),
                'pc' => Money::fromMinor($v['pc']),
                'close_d' => Money::fromMinor(max($close, 0)),
                'close_c' => Money::fromMinor(max(-$close, 0)),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => array_map(fn ($m) => Money::fromMinor($m), $totals),
            'balanced' => $totals['open_d'] === $totals['open_c'] && $totals['pd'] === $totals['pc'] && $totals['close_d'] === $totals['close_c'],
        ];
    }

    private function scope(array $accountIds, ?array $branchIds): Builder
    {
        $q = JournalLine::query()->whereIn('account_id', $accountIds);
        if ($branchIds !== null) {
            $q->whereIn('branch_id', $branchIds);
        }

        return $q;
    }

    private function signed($debit, $credit, bool $debitNature): int
    {
        $diff = Money::toMinor($debit) - Money::toMinor($credit);

        return $debitNature ? $diff : -$diff;
    }
}
