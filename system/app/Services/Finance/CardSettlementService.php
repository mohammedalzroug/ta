<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CardSettlement;
use App\Models\JournalLine;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * تسوية مبيعات البطاقات اليومية:
 *  مبيعات البطاقة تُسجل عند البيع في «وسيط البطاقات المصرفية».
 *  بعد تأكيد إجمالي اليوم: مدين عمولات البطاقات (النسبة من الإعدادات) + مدين شركة خدمات الدفع (الصافي)
 *  / دائن وسيط البطاقات (الإجمالي). وعند إيداع الشركة للصافي في المصرف يُعمل سند تحويل منها إلى المصرف.
 */
class CardSettlementService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    public static function rate(): string
    {
        return (string) (Setting::get('card_fee_rate') ?: '0');
    }

    /**
     * مبيعات البطاقة في اليوم (صافي حركة الوسيط في التاريخ دون التسويات) ورصيد الوسيط غير المسوّى حتى التاريخ.
     * مع الفرع: ماكينة ذلك الفرع فقط — تشمل ما دُفع عليها من فواتير فرع آخر (عند تعطل ماكينته).
     */
    public function preview(string $date, ?int $branchId = null): array
    {
        $clearing = Account::bySystemKey('card_clearing');
        $row = JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $clearing->id)->whereDate('journal_lines.entry_date', $date)
            ->when($branchId, fn ($q) => $q->where('journal_lines.branch_id', $branchId))
            ->where(fn ($q) => $q->whereNull('e.source_type')->orWhere('e.source_type', '!=', 'card_settlement'))
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')->first();
        $day = Money::toMinor($row->d) - Money::toMinor($row->c);
        $open = $this->treasury->balance($clearing, $date)['base'];
        if ($branchId) {
            $open = min($open, $this->branchOpen($date)[$branchId] ?? 0);
        }

        return ['day' => Money::fromMinor($day), 'open' => Money::fromMinor($open), 'rate' => self::rate(),
            'settled' => CardSettlement::whereDate('settle_date', $date)->get()];
    }

    /**
     * رصيد الوسيط غير المسوّى لكل ماكينة (فرع) حتى التاريخ.
     * الحركات بلا فرع (تسويات قديمة على مستوى الشركة) تُخصم من الفروع بالترتيب حتى لا يُسوّى نفس المبلغ مرتين.
     */
    public function branchOpen(string $date): array
    {
        $clearing = Account::bySystemKey('card_clearing');
        $rows = JournalLine::query()->where('account_id', $clearing->id)->whereDate('entry_date', '<=', $date)
            ->groupBy('branch_id')->selectRaw('branch_id, COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->get();
        $open = [];
        $pool = 0;
        foreach ($rows as $r) {
            $net = Money::toMinor($r->d) - Money::toMinor($r->c);
            $r->branch_id ? $open[(int) $r->branch_id] = $net : $pool += $net;
        }
        ksort($open);
        foreach ($open as $b => $v) {
            if ($pool >= 0) {
                break;
            }
            $take = min(max(0, $v), -$pool);
            $open[$b] -= $take;
            $pool += $take;
        }

        return array_map(fn ($v) => max(0, $v), $open);
    }

    public function post(array $data, User $user): CardSettlement
    {
        $date = Carbon::parse($data['settle_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $gross = Money::toMinor($data['gross'] ?? 0);
        if ($gross <= 0) {
            throw new AccountingException('أدخل إجمالي البطاقات المؤكد.');
        }
        $branch = ! empty($data['branch_id']) ? (\App\Models\Branch::find((int) $data['branch_id']) ?? throw new AccountingException('الفرع غير موجود.')) : null;
        $p = $this->preview($date, $branch?->id);
        if ($gross > Money::toMinor($p['open'])) {
            throw new AccountingException('الإجمالي أكبر من رصيد مبيعات البطاقات غير المسوّاة'.($branch ? " على ماكينة {$branch->name}" : '').' حتى '.$date.' ('.amount($p['open']).' د.ل).');
        }
        $rate = (string) ($data['rate'] ?? self::rate());
        if ((float) $rate < 0 || (float) $rate >= 100) {
            throw new AccountingException('نسبة العمولة غير صحيحة.');
        }
        $fee = (int) round($gross * (float) $rate / 100);
        $net = $gross - $fee;
        $processor = Account::bySystemKey('card_processor') ?? throw new AccountingException('حساب شركة خدمات الدفع غير موجود. شغّل تحديث النظام.');

        return DB::transaction(function () use ($date, $year, $gross, $fee, $net, $rate, $p, $processor, $data, $user, $branch) {
            $s = CardSettlement::create([
                'number' => sprintf('CS-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("card_settlement.{$year->id}")),
                'settle_date' => $date, 'branch_id' => $branch?->id ?? $user->branch_id, 'per_branch' => (bool) $branch, 'card_sales' => $p['day'], 'gross' => Money::fromMinor($gross),
                'rate' => $rate, 'fee' => Money::fromMinor($fee), 'net' => Money::fromMinor($net), 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $lines = [];
            if ($fee > 0) {
                $lines[] = ['account' => 'exp_card_fees', 'debit' => Money::fromMinor($fee), 'memo' => "عمولة {$rate}%"];
            }
            $lines[] = ['account' => $processor, 'debit' => Money::fromMinor($net), 'memo' => 'صافي مستحق من شركة خدمات الدفع'];
            if ($branch) {
                $lines[] = ['account' => 'card_clearing', 'credit' => Money::fromMinor($gross), 'branch_id' => $branch->id];
            } else {
                // كل الماكينات: يُوزّع الدائن على الفروع حسب رصيد كل ماكينة غير المسوّى (موازنة الفروع تُضاف تلقائياً)
                $left = $gross;
                foreach ($this->branchOpen($date) as $b => $v) {
                    if ($left <= 0) {
                        break;
                    }
                    if (($take = min($v, $left)) > 0) {
                        $lines[] = ['account' => 'card_clearing', 'credit' => Money::fromMinor($take), 'branch_id' => $b];
                        $left -= $take;
                    }
                }
                if ($left > 0) {
                    $lines[] = ['account' => 'card_clearing', 'credit' => Money::fromMinor($left)];
                }
            }
            $entry = $this->journal->post(['entry_date' => $date, 'description' => "تسوية مبيعات البطاقات {$s->number} ليوم {$date}".($branch ? " — ماكينة {$branch->name}" : ''),
                'reference' => $s->number, 'branch_id' => $branch?->id,
                'source_type' => 'card_settlement', 'source_id' => $s->id, 'lines' => $lines], ['exact' => true]);
            $s->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('card.settle', "تسوية البطاقات {$s->number}", $s, ['gross' => $s->gross, 'fee' => $s->fee]);

            return $s;
        });
    }
}
