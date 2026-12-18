<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /** عدد الحركات في صفحة كشف الحساب */
    public const PER_PAGE = 300;

    /**
     * دفتر الأستاذ لحساب (يشمل الحسابات الفرعية تحته إن كان تجميعياً)
     *
     * @param  int[]|null  $branchIds
     */
    public function ledger(Account $account, string $from, string $to, ?array $branchIds = null, ?int $page = null, int $perPage = self::PER_PAGE): array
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

        $period = fn () => $this->scope($ids, $branchIds)
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->orderBy('entry_date')->orderBy('journal_entry_id')->orderBy('line_no');
        // الأرقام فقط لكل الفترة (خفيفة)، ثم تحميل تفاصيل الصفحة المعروضة فقط
        $nums = $period()->get(['id', 'debit', 'credit', 'fx_debit', 'fx_credit']);
        $count = $nums->count();
        $pages = $page === null ? 1 : max(1, (int) ceil($count / $perPage));
        $page = $page === null ? null : min(max(1, $page), $pages);
        $start = $page === null ? 0 : ($page - 1) * $perPage;
        $end = $page === null ? $count : min($count, $start + $perPage);

        $pageBalances = [];
        $totalDebit = 0;
        $totalCredit = 0;
        $pageOpening = $balance;
        $pageOpeningFx = $fxBalance;
        foreach ($nums as $i => $n) {
            if ($i === $start) {
                $pageOpening = $balance;
                $pageOpeningFx = $fxBalance;
            }
            $balance += $this->signed($n->debit, $n->credit, $debitNature);
            $fxBalance += $this->signed($n->fx_debit, $n->fx_credit, $debitNature);
            $totalDebit += Money::toMinor($n->debit);
            $totalCredit += Money::toMinor($n->credit);
            if ($i >= $start && $i < $end) {
                $pageBalances[$n->id] = [$balance, $fxBalance];
            }
        }
        $lines = $pageBalances ? JournalLine::with(['entry:id,number,description,source_type,status', 'account:id,code,name', 'branch:id,name'])
            ->whereIn('id', array_keys($pageBalances))->get()->keyBy('id') : collect();
        $rows = [];
        foreach ($pageBalances as $id => [$b, $fb]) {
            $rows[] = ['line' => $lines[$id], 'balance' => Money::fromMinor($b), 'fx_balance' => Money::fromMinor($fb)];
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
            // صفحات: الرصيد المنقول من الصفحة السابقة
            'page' => $page ?? 1, 'pages' => $pages, 'count' => $count, 'per_page' => $perPage,
            'page_opening' => Money::fromMinor($pageOpening), 'page_opening_fx' => Money::fromMinor($pageOpeningFx),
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
    /** $rootId: حساب رئيسي — يُعرض هو وحساباته الفرعية فقط (مثل العملاء أو الموردين أو المصروفات) */
    public function trialBalance(string $from, string $to, ?array $branchIds = null, int $maxLevel = 99, bool $hideZero = true, ?int $rootId = null): array
    {
        $accounts = Account::query()->orderBy('code')->get();
        $byId = $accounts->keyBy('id');
        $inRoot = function (Account $a) use ($rootId, $byId) {
            for ($id = $a->id; $id !== null && isset($byId[$id]); $id = $byId[$id]->parent_id) {
                if ($id === $rootId) {
                    return true;
                }
            }

            return false;
        };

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
            if ($rootId && ! $inRoot($a)) {
                continue;
            }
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

            if ($a->level > $maxLevel || ($hideZero && $isZero && $a->id !== $rootId)) {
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
            'root' => $rootId ? $byId[$rootId] ?? null : null,
            'balanced' => $rootId ? null : $totals['open_d'] === $totals['open_c'] && $totals['pd'] === $totals['pc'] && $totals['close_d'] === $totals['close_c'],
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
