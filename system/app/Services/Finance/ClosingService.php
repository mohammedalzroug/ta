<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\FxRevaluation;
use App\Models\JournalLine;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * نهاية الفترة:
 *  - إعادة تقييم كل حسابات الدولار (الخزائن، العملاء والموردون بالدولار) بسعر الإقفال: الفرق إلى فروقات الصرف.
 *  - إقفال الفترات حتى تاريخ (منع الترحيل).
 *  - إقفال السنة المالية: ترحيل أرصدة الإيرادات والمصروفات إلى الأرباح المحتجزة وقفل السنة.
 */
class ClosingService
{
    public function __construct(private JournalService $journal) {}

    /** معاينة إعادة التقييم: لكل حساب دولار رصيده بالدولار وبالدينار والقيمة الجديدة والفرق (بالوحدات الصغرى) */
    public function revaluationPreview(string $date, string $rate): array
    {
        $ids = Account::where('is_group', false)->where('currency_code', 'USD')->pluck('id');
        $sums = JournalLine::whereIn('account_id', $ids)->whereDate('entry_date', '<=', $date)
            ->selectRaw('account_id, SUM(debit) d, SUM(credit) c, SUM(fx_debit) fd, SUM(fx_credit) fc')->groupBy('account_id')->get()->keyBy('account_id');
        $accounts = Account::whereIn('id', $ids)->orderBy('code')->get();
        $rows = [];
        foreach ($accounts as $a) {
            $s = $sums[$a->id] ?? null;
            if (! $s) {
                continue;
            }
            $fx = Money::toMinor($s->fd) - Money::toMinor($s->fc);
            $base = Money::toMinor($s->d) - Money::toMinor($s->c);
            $target = (int) round($fx * (float) $rate);
            if ($fx === 0 && $base === 0) {
                continue;
            }
            $rows[] = ['account' => $a, 'fx' => $fx, 'base' => $base, 'target' => $target, 'diff' => $target - $base];
        }

        return $rows;
    }

    public function revalue(string $date, $rate, User $user): FxRevaluation
    {
        $date = Carbon::parse($date)->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $rate = ($rate !== null && $rate !== '') ? $rate : ExchangeRate::rateFor('USD', $date);
        if (! $rate || ! is_numeric($rate) || (float) $rate <= 0) {
            throw new AccountingException("أدخل سعر صرف الإقفال بتاريخ {$date}.");
        }
        $rate = number_format((float) $rate, 4, '.', '');
        $rows = array_filter($this->revaluationPreview($date, $rate), fn ($r) => $r['diff'] !== 0);
        if (! $rows) {
            throw new AccountingException('لا توجد فروقات تقييم بهذا السعر.');
        }

        return DB::transaction(function () use ($date, $year, $rate, $rows, $user) {
            $lines = [];
            $gain = $loss = 0;
            foreach ($rows as $r) {
                $d = $r['diff'];
                $lines[] = ['account' => $r['account'], ($d > 0 ? 'debit' : 'credit') => Money::fromMinor(abs($d)), 'memo' => 'إعادة تقييم @ '.rtrim(rtrim($rate, '0'), '.')];
                $d > 0 ? $gain += $d : $loss -= $d;
            }
            $net = $gain - $loss;
            if ($net !== 0) {
                $lines[] = ['account' => 'fx_differences', ($net > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($net)), 'memo' => $net > 0 ? 'ربح إعادة تقييم' : 'خسارة إعادة تقييم'];
            }
            $rev = FxRevaluation::create([
                'number' => sprintf('FX-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("fx_reval.{$year->id}")),
                'reval_date' => $date, 'rate' => $rate, 'gain' => Money::fromMinor($gain), 'loss' => Money::fromMinor($loss), 'created_by' => $user->id,
                'lines' => array_values(array_map(fn ($r) => ['account_id' => $r['account']->id, 'name' => $r['account']->fullName(), 'fx' => Money::fromMinor($r['fx']),
                    'base' => Money::fromMinor($r['base']), 'target' => Money::fromMinor($r['target']), 'diff' => Money::fromMinor($r['diff'])], $rows)),
            ]);
            $entry = $this->journal->post(['entry_date' => $date, 'description' => "إعادة تقييم أرصدة الدولار بسعر {$rate} — {$rev->number}",
                'reference' => $rev->number, 'source_type' => 'fx_revaluation', 'source_id' => $rev->id, 'lines' => $lines], ['allow_base_only' => true, 'exact' => true]);
            $rev->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('fx.revalue', "إعادة تقييم الدولار {$rev->number}", $rev, ['rate' => $rate, 'gain' => $rev->gain, 'loss' => $rev->loss]);

            return $rev;
        });
    }

    public function lockUntil(?string $date, User $user): void
    {
        $date = $date ? Carbon::parse($date)->toDateString() : '';
        if ($date && $date > now()->toDateString()) {
            throw new AccountingException('لا يمكن إقفال فترة مستقبلية.');
        }
        Setting::put('locked_until', $date);
        AuditLog::record('period.lock', $date ? "إقفال الفترات حتى {$date}" : 'إلغاء إقفال الفترات');
    }

    /**
     * إقفال السنة: قيد بتاريخ آخر يوم يصفّر الإيرادات والمصروفات إلى حساب «الأرباح والخسائر»، ثم تُقفل السنة.
     * بعدها يوزّع المحاسب الربح بقيد يومية في السنة الجديدة: من «الأرباح والخسائر» إلى جاري الشركاء أو الأرباح المرحلة.
     */
    public function closeYear(FiscalYear $year, User $user): FiscalYear
    {
        if (! $year->isOpen()) {
            throw new AccountingException("السنة {$year->name} مقفلة مسبقاً.");
        }
        if ($year->end_date->toDateString() >= now()->toDateString()) {
            throw new AccountingException("لا تُقفل السنة {$year->name} قبل انتهائها.");
        }
        if (FiscalYear::where('start_date', '<', $year->start_date)->where('status', 'open')->exists()) {
            throw new AccountingException('أقفل السنوات السابقة أولاً.');
        }
        $next = FiscalYear::forDate($year->end_date->copy()->addDay()->toDateString());
        if (! $next || ! $next->isOpen()) {
            throw new AccountingException('أضف السنة المالية التالية وافتحها قبل الإقفال.');
        }
        $end = $year->end_date->toDateString();
        $ids = Account::whereIn('type', ['revenue', 'expense'])->where('is_group', false)->pluck('id');
        $sums = JournalLine::whereIn('account_id', $ids)->whereDate('entry_date', '>=', $year->start_date->toDateString())->whereDate('entry_date', '<=', $end)
            ->selectRaw('account_id, branch_id, SUM(debit) d, SUM(credit) c')->groupBy('account_id', 'branch_id')->get();

        return DB::transaction(function () use ($year, $user, $end, $sums) {
            // قيد الإقفال بتاريخ آخر يوم في السنة حتى لو كانت الفترة مقفلة
            $lock = (string) Setting::get('locked_until');
            if ($lock !== '' && $lock >= $end) {
                Setting::put('locked_until', '');
            }
            $lines = [];
            $net = []; // صافي الربح لكل فرع
            foreach ($sums as $s) {
                $bal = Money::toMinor($s->d) - Money::toMinor($s->c); // موجب = مدين (مصروف)
                if ($bal === 0) {
                    continue;
                }
                $lines[] = ['account_id' => $s->account_id, 'branch_id' => $s->branch_id, ($bal > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($bal))];
                $net[$s->branch_id ?? 0] = ($net[$s->branch_id ?? 0] ?? 0) - $bal;
            }
            foreach ($net as $branch => $p) {
                if ($p !== 0) {
                    $lines[] = ['account' => 'current_year_pl', 'branch_id' => $branch ?: null, ($p > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($p)),
                        'memo' => ($p > 0 ? 'صافي ربح ' : 'صافي خسارة ').$year->name];
                }
            }
            $entry = $lines ? $this->journal->post(['entry_date' => $end, 'description' => "قيد إقفال السنة المالية {$year->name}",
                'reference' => 'CLOSE-'.$year->name, 'source_type' => 'year_close', 'source_id' => $year->id, 'lines' => $lines]) : null;
            $year->update(['status' => 'closed', 'closed_at' => now(), 'closing_entry_id' => $entry?->id, 'closed_by' => $user->id]);
            Setting::put('locked_until', max($lock, $end));
            AuditLog::record('year.close', "إقفال السنة المالية {$year->name}", $year, ['net' => Money::fromMinor(array_sum($net))]);

            return $year;
        });
    }
}
