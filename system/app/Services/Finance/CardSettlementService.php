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
            $b = JournalLine::query()->where('account_id', $clearing->id)->where('branch_id', $branchId)->whereDate('entry_date', '<=', $date)
                ->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();
            // التسويات القديمة كانت على مستوى الشركة: لا يتجاوز رصيد الفرع رصيد الشركة
            $open = max(0, min($open, Money::toMinor($b->d) - Money::toMinor($b->c)));
        }

        return ['day' => Money::fromMinor($day), 'open' => Money::fromMinor($open), 'rate' => self::rate(),
            'settled' => CardSettlement::whereDate('settle_date', $date)->get()];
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
            $lines[] = ['account' => 'card_clearing', 'credit' => Money::fromMinor($gross)];
            $entry = $this->journal->post(['entry_date' => $date, 'description' => "تسوية مبيعات البطاقات {$s->number} ليوم {$date}".($branch ? " — ماكينة {$branch->name}" : ''),
                'reference' => $s->number, 'branch_id' => $branch?->id,
                'source_type' => 'card_settlement', 'source_id' => $s->id, 'lines' => $lines], ['exact' => true]);
            $s->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('card.settle', "تسوية البطاقات {$s->number}", $s, ['gross' => $s->gross, 'fee' => $s->fee]);

            return $s;
        });
    }
}
