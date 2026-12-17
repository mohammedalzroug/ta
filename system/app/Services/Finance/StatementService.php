<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * القوائم المالية من دفتر الأستاذ مباشرة:
 *  قائمة الدخل لفترة (بدون قيد إقفال السنة)، والميزانية العمومية في تاريخ
 *  مع صافي الربح غير المقفل ضمن حقوق الملكية.
 */
class StatementService
{
    /** صافي كل حساب حركة (مدين − دائن) بالوحدات الصغرى */
    private function nets(?string $from, string $to, ?array $branchIds, bool $excludeClosing): array
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->whereDate('journal_lines.entry_date', '>=', $from))
            ->whereDate('journal_lines.entry_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('journal_lines.branch_id', $branchIds))
            ->when($excludeClosing, fn ($q) => $q->where('journal_entries.source_type', '!=', 'year_close'))
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) d, SUM(journal_lines.credit) c')
            ->groupBy('journal_lines.account_id')->get()
            ->mapWithKeys(fn ($r) => [$r->account_id => Money::toMinor($r->d) - Money::toMinor($r->c)])->all();
    }

    /**
     * أقسام نوع حسابات: الأبناء المباشرون للجذر، ولكل قسم حساباته (المستوى الثاني تحته مجمّعاً) بقيمة في اتجاه طبيعة النوع.
     *
     * @return list<array{account:Account, total:int, rows:list<array{account:Account, amount:int}>}>
     */
    private function sections(string $type, array $nets, Collection $all): array
    {
        $sign = in_array($type, ['asset', 'expense'], true) ? 1 : -1;
        $root = $all->first(fn ($a) => $a->type === $type && $a->parent_id === null);
        if (! $root) {
            return [];
        }
        $children = $all->groupBy('parent_id');
        $sumOf = function (Account $a) use (&$sumOf, $children, $nets, $sign): int {
            $v = ($nets[$a->id] ?? 0) * $sign;
            foreach ($children[$a->id] ?? [] as $c) {
                $v += $sumOf($c);
            }

            return $v;
        };
        $out = [];
        foreach ($children[$root->id] ?? [] as $sec) {
            $rows = [];
            foreach ($sec->is_group ? ($children[$sec->id] ?? []) : [$sec] as $a) {
                $v = $sumOf($a);
                if ($v !== 0) {
                    $rows[] = ['account' => $a, 'amount' => $v];
                }
            }
            $total = $sumOf($sec);
            if ($rows || $total !== 0) {
                $out[] = ['account' => $sec, 'total' => $total, 'rows' => $rows];
            }
        }

        return $out;
    }

    public function income(string $from, string $to, ?array $branchIds = null): array
    {
        $all = Account::orderBy('code')->get();
        $nets = $this->nets($from, $to, $branchIds, true);
        $rev = $this->sections('revenue', $nets, $all);
        $exp = $this->sections('expense', $nets, $all);
        $salesKey = Account::bySystemKey('sales_revenues')->id;
        $cogsKey = Account::bySystemKey('cost_of_sales')->id;
        $net = fn ($list, $id) => collect($list)->firstWhere('account.id', $id)['total'] ?? 0;
        $totalRev = array_sum(array_column($rev, 'total'));
        $totalExp = array_sum(array_column($exp, 'total'));
        $sales = $net($rev, $salesKey);
        $cogs = $net($exp, $cogsKey);

        return [
            'revenues' => $rev, 'expenses' => $exp,
            'net_sales' => $sales, 'cogs' => $cogs, 'gross' => $sales - $cogs,
            'other_revenues' => array_values(array_filter($rev, fn ($s) => $s['account']->id !== $salesKey)),
            'operating' => array_values(array_filter($exp, fn ($s) => $s['account']->id !== $cogsKey)),
            'total_revenue' => $totalRev, 'total_expense' => $totalExp, 'net' => $totalRev - $totalExp,
            'margin' => $sales ? round(($sales - $cogs) / $sales * 100, 1) : null,
        ];
    }

    public function balanceSheet(string $asOf, ?array $branchIds = null): array
    {
        $all = Account::orderBy('code')->get();
        $nets = $this->nets(null, $asOf, $branchIds, false);
        $assets = $this->sections('asset', $nets, $all);
        $liab = $this->sections('liability', $nets, $all);
        $equity = $this->sections('equity', $nets, $all);
        // الربح غير المقفل = أرصدة الإيرادات والمصروفات حتى التاريخ (السنوات المقفلة صفّرها قيد الإقفال)
        $profit = array_sum(array_column($this->sections('revenue', $nets, $all), 'total')) - array_sum(array_column($this->sections('expense', $nets, $all), 'total'));
        $ta = array_sum(array_column($assets, 'total'));
        $tl = array_sum(array_column($liab, 'total'));
        $te = array_sum(array_column($equity, 'total')) + $profit;

        return ['assets' => $assets, 'liabilities' => $liab, 'equity' => $equity, 'profit' => $profit,
            'total_assets' => $ta, 'total_liabilities' => $tl, 'total_equity' => $te, 'balanced' => $ta === $tl + $te];
    }

    /**
     * المصروفات حسب الحساب والشهر (بدون تكلفة البضاعة المباعة): [account_id => [YYYY-MM => minor]]
     * التجميع بالشهر في PHP ليعمل على SQLite وMySQL.
     */
    public function expensesByMonth(string $from, string $to, ?array $branchIds = null): array
    {
        $cogs = Account::bySystemKey('cogs')->id;
        $rows = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('accounts.type', 'expense')->where('journal_lines.account_id', '!=', $cogs)
            ->whereDate('journal_lines.entry_date', '>=', $from)->whereDate('journal_lines.entry_date', '<=', $to)
            ->where('journal_entries.source_type', '!=', 'year_close')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('journal_lines.branch_id', $branchIds))
            ->selectRaw('journal_lines.account_id, journal_lines.entry_date, SUM(journal_lines.debit) d, SUM(journal_lines.credit) c')
            ->groupBy('journal_lines.account_id', 'journal_lines.entry_date')->get();
        $out = [];
        foreach ($rows as $r) {
            $m = substr((string) $r->entry_date, 0, 7);
            $out[$r->account_id][$m] = ($out[$r->account_id][$m] ?? 0) + Money::toMinor($r->d) - Money::toMinor($r->c);
        }

        return $out;
    }
}
