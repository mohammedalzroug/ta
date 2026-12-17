<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * أعمار ديون طرف (مورد أو عميل) بطريقة الوارد أولاً: كل سداد يُطبَّق على أقدم الفواتير.
 * العمر من تاريخ الحركة، و"المتأخر" ما تجاوز تاريخ استحقاقه.
 * القيود المعكوسة وقيود عكسها لا تدخل.
 */
class PartyAging
{
    public const BUCKETS = ['0_30' => 'حتى 30 يوماً', '31_60' => '31–60', '61_90' => '61–90', 'over_90' => 'أكثر من 90'];

    /**
     * @param  string  $side  جهة الدين: credit للمورد (الفواتير دائنة)، debit للعميل (الفواتير مدينة)
     * @param  array<string, array{class-string, ?string}>  $invoiceSources  نوع القيد => [موديل الفاتورة، حقل المرجع الخارجي]
     * @param  list<string>  $termSources  أنواع قيود يُحسب استحقاقها بعدد أيام السداد
     * @return array{buckets:array<string,string>, total:string, advance:string, overdue:string, open:list<array>}
     */
    public static function compute(Account $account, bool $usd, string $side, int $paymentDays, array $invoiceSources, array $termSources = [], ?string $asOf = null, array $labels = []): array
    {
        $asOf = Carbon::parse($asOf ?? now())->startOfDay();
        $lines = JournalLine::with('entry:id,number,reference,source_type,source_id,description,status')
            ->where('account_id', $account->id)->whereDate('entry_date', '<=', $asOf->toDateString())
            ->orderBy('entry_date')->orderBy('journal_entry_id')->get()
            ->reject(fn ($l) => $l->entry->status === 'reversed' || $l->entry->source_type === 'reversal');

        $invoices = [];
        foreach ($invoiceSources as $type => [$class, $extField]) {
            $ids = $lines->filter(fn ($l) => $l->entry->source_type === $type)->pluck('entry.source_id')->unique();
            $invoices[$type] = $ids->isEmpty() ? collect() : $class::whereIn('id', $ids)->get()->keyBy('id');
        }

        $open = [];
        $paid = 0;
        $other = $side === 'credit' ? 'debit' : 'credit';
        foreach ($lines as $l) {
            $add = Money::toMinor($usd ? $l->{'fx_'.$side} : $l->{$side});
            $sub = Money::toMinor($usd ? $l->{'fx_'.$other} : $l->{$other});
            if ($add > 0) {
                $e = $l->entry;
                $inv = isset($invoices[$e->source_type]) ? $invoices[$e->source_type]->get($e->source_id) : null;
                $due = $inv?->due_date
                    ? Carbon::parse($inv->due_date)
                    : (in_array($e->source_type, $termSources, true) ? $l->entry_date->copy()->addDays($paymentDays) : $l->entry_date->copy());
                $extField = $invoiceSources[$e->source_type][1] ?? null;
                $ref = $inv ? $inv->number : ($labels[$e->source_type] ?? ($e->reference ?: $e->number));
                $open[] = ['date' => $l->entry_date->copy(), 'due' => $due, 'ref' => $ref, 'ext_ref' => $inv && $extField ? $inv->{$extField} : null,
                    'desc' => $e->description, 'source_url' => $e->sourceUrl(), 'amount' => $add, 'remaining' => $add];
            }
            $paid += $sub;
        }
        foreach ($open as &$o) {
            $take = min($paid, $o['remaining']);
            $o['remaining'] -= $take;
            $paid -= $take;
        }
        unset($o);

        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0);
        $overdue = 0;
        $rows = [];
        foreach ($open as $o) {
            if ($o['remaining'] <= 0) {
                continue;
            }
            $age = (int) $o['date']->diffInDays($asOf);
            $key = $age <= 30 ? '0_30' : ($age <= 60 ? '31_60' : ($age <= 90 ? '61_90' : 'over_90'));
            $buckets[$key] += $o['remaining'];
            $late = $o['due']->lt($asOf);
            if ($late) {
                $overdue += $o['remaining'];
            }
            $rows[] = ['date' => $o['date'], 'due' => $o['due'], 'age' => $age, 'late' => $late, 'ref' => $o['ref'], 'ext_ref' => $o['ext_ref'],
                'desc' => $o['desc'], 'source_url' => $o['source_url'], 'amount' => Money::fromMinor($o['amount']), 'remaining' => Money::fromMinor($o['remaining'])];
        }

        return [
            'buckets' => array_map(fn ($v) => Money::fromMinor($v), $buckets),
            'total' => Money::fromMinor(array_sum($buckets) - $paid),
            'advance' => Money::fromMinor($paid),
            'overdue' => Money::fromMinor($overdue),
            'open' => $rows,
        ];
    }
}
