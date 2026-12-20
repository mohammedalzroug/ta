<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Setting;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * محرك القيود: كل عملية في المنظومة تمر من هنا.
 * يضمن: توازن المدين والدائن، السنة المالية مفتوحة، عدم الترحيل على حساب تجميعي،
 * وتسجيل مبلغ العملة الأجنبية وسعر الصرف لحسابات الدولار.
 */
class JournalService
{
    /**
     * @param array{
     *   entry_date:string, description:string, reference?:string|null, branch_id?:int|null,
     *   source_type?:string, source_id?:int|null,
     *   lines: array<int, array{account_id?:int, account?:string|Account, debit?:mixed, credit?:mixed,
     *     fx_debit?:mixed, fx_credit?:mixed, fx_rate?:mixed, branch_id?:int|null, memo?:string|null}>
     * } $data
     * @param array{manual?:bool, allow_base_only?:bool} $options
     */
    public function post(array $data, array $options = []): JournalEntry
    {
        $date = Carbon::parse($data['entry_date'])->toDateString();
        $fiscalYear = $this->assertDateIsOpen($date);
        $branchId = $data['branch_id'] ?? null;

        $lines = [];
        $totalDebit = 0;
        $totalCredit = 0;
        foreach (array_values($data['lines'] ?? []) as $i => $line) {
            $prepared = $this->prepareLine($line, $i + 1, $branchId, $date, $options);
            if ($prepared === null) {
                continue; // سطر فارغ
            }
            $totalDebit += Money::toMinor($prepared['debit']);
            $totalCredit += Money::toMinor($prepared['credit']);
            $lines[] = $prepared;
        }

        if (count($lines) < 2) {
            throw new AccountingException('القيد يحتاج سطرين على الأقل.');
        }
        if ($totalDebit !== $totalCredit) {
            throw new AccountingException(sprintf(
                'القيد غير متوازن: مجموع المدين %s ومجموع الدائن %s (الفرق %s).',
                Money::fromMinor($totalDebit), Money::fromMinor($totalCredit), Money::fromMinor($totalDebit - $totalCredit)
            ));
        }
        if ($totalDebit === 0) {
            throw new AccountingException('لا يمكن ترحيل قيد قيمته صفر.');
        }
        $lines = $this->balanceBranches($lines, $branchId);

        return DB::transaction(function () use ($data, $date, $fiscalYear, $branchId, $lines, $totalDebit) {
            $seq = NumberSequence::next('journal.'.$fiscalYear->id);
            $entry = JournalEntry::create([
                'number' => sprintf('JV-%s-%05d', Carbon::parse($fiscalYear->start_date)->format('Y'), $seq),
                'entry_date' => $date,
                'fiscal_year_id' => $fiscalYear->id,
                'branch_id' => $branchId,
                'description' => $data['description'],
                'reference' => $data['reference'] ?? null,
                'source_type' => $data['source_type'] ?? 'manual',
                'source_id' => $data['source_id'] ?? null,
                'reversal_of_id' => $data['reversal_of_id'] ?? null,
                'status' => 'posted',
                'total' => Money::fromMinor($totalDebit),
                'created_by' => auth()->id(),
                'shift_id' => $data['shift_id'] ?? $this->shiftFor($lines),
            ]);
            foreach ($lines as $line) {
                $entry->lines()->create($line);
            }
            $this->assertCashNotNegative($lines, $date);
            AuditLog::record('journal.post', "ترحيل القيد {$entry->number}: {$entry->description}", $entry, ['total' => $entry->total]);

            return $entry->load('lines.account');
        });
    }

    /**
     * كل سطر بلا فرع يتبع فرع القيد (أو فرع أول سطر). وإن امتد القيد على أكثر من فرع يُضاف حساب «جاري الفروع» الوسيط
     * لكل فرع بالفرق، فيتوازن ميزان كل فرع وميزانيته وحده، ويبقى رصيد الحساب الوسيط صفراً على مستوى الشركة.
     */
    private function balanceBranches(array $lines, ?int $branchId): array
    {
        $fallback = $branchId ?? collect($lines)->pluck('branch_id')->filter()->first();
        if ($fallback === null) {
            return $lines;
        }
        $nets = [];
        foreach ($lines as &$l) {
            $l['branch_id'] ??= $fallback;
            $nets[$l['branch_id']] = ($nets[$l['branch_id']] ?? 0) + Money::toMinor($l['debit']) - Money::toMinor($l['credit']);
        }
        unset($l);
        $nets = array_filter($nets);
        if (! $nets || ! ($clearing = Account::query()->where('system_key', 'inter_branch')->first())) {
            return $lines;
        }
        $no = count($lines);
        foreach ($nets as $branch => $net) {
            $lines[] = [
                'line_no' => ++$no, 'account_id' => $clearing->id, 'branch_id' => $branch, 'entry_date' => $lines[0]['entry_date'],
                'debit' => Money::fromMinor(max(0, -$net)), 'credit' => Money::fromMinor(max(0, $net)),
                'currency_code' => null, 'fx_rate' => null, 'fx_debit' => '0.000', 'fx_credit' => '0.000', 'memo' => 'موازنة بين الفروع',
            ];
        }

        return $lines;
    }

    /** عكس قيد مرحّل بقيد جديد مدينه دائن ودائنه مدين */
    public function reverse(JournalEntry $entry, string $date, ?string $reason = null): JournalEntry
    {
        if ($entry->isReversed()) {
            throw new AccountingException("القيد {$entry->number} معكوس مسبقاً.");
        }
        if ($entry->source_type === 'reversal') {
            throw new AccountingException('لا يمكن عكس قيد عكسي.');
        }

        $lines = $entry->lines->map(fn (JournalLine $l) => [
            'account_id' => $l->account_id,
            'branch_id' => $l->branch_id,
            'debit' => $l->credit,
            'credit' => $l->debit,
            'fx_debit' => $l->fx_credit,
            'fx_credit' => $l->fx_debit,
            'fx_rate' => $l->fx_rate,
            'memo' => $l->memo,
        ])->all();

        return DB::transaction(function () use ($entry, $date, $reason, $lines) {
            $reversal = $this->post([
                'entry_date' => $date,
                'description' => "عكس القيد {$entry->number}".($reason ? " — {$reason}" : ''),
                'reference' => $entry->number,
                'branch_id' => $entry->branch_id,
                'source_type' => 'reversal',
                'reversal_of_id' => $entry->id,
                'shift_id' => $entry->shift_id,
                'lines' => $lines,
            ], ['allow_base_only' => true, 'exact' => true]);

            $entry->update(['status' => 'reversed', 'reversed_by_id' => $reversal->id]);

            return $reversal;
        });
    }

    /**
     * الحركة على خزينة كاشير ورديته مفتوحة تُنسب لتلك الوردية تلقائياً،
     * حتى يُحسب النقد المتوقع عند الإقفال من حركات الوردية فقط.
     */
    private function shiftFor(array $lines): ?int
    {
        $ids = array_unique(array_column($lines, 'account_id'));
        $shifts = \App\Models\Shift::where('status', 'open')->whereNotNull('opening_cash')->whereIn('cash_account_id', $ids)->pluck('id');

        return $shifts->count() === 1 ? $shifts->first() : null;
    }

    /**
     * لا يُصرف من صندوق نقدي (دينار أو خزنة الدولار) أكثر من رصيده:
     * يُفحص الرصيد بتاريخ القيد وبآخر رصيد، بالدينار وبالدولار.
     */
    private function assertCashNotNegative(array $lines, string $date): void
    {
        $net = [];
        foreach ($lines as $l) {
            $net[$l['account_id']] = ($net[$l['account_id']] ?? 0) + Money::toMinor($l['debit']) - Money::toMinor($l['credit']);
        }
        foreach ($net as $accountId => $n) {
            if ($n >= 0) {
                continue; // القيد لا يُخرج منه شيئاً
            }
            $account = Account::find($accountId);
            if (! $this->isCashBox($account)) {
                continue;
            }
            foreach ([$date, null] as $asOf) {
                $row = JournalLine::query()->where('account_id', $accountId)
                    ->when($asOf, fn ($q) => $q->whereHas('entry', fn ($e) => $e->whereDate('entry_date', '<=', $asOf)))
                    ->selectRaw('COALESCE(SUM(debit - credit), 0) base, COALESCE(SUM(fx_debit - fx_credit), 0) fx')->first();
                $base = Money::toMinor($row->base);
                $fx = Money::toMinor($row->fx);
                $usd = $account->currency_code === 'USD';
                if ($base < 0 || ($usd && $fx < 0)) {
                    $shown = $usd ? number_format(($fx - $this->lineFx($lines, $accountId)) / 1000, 2).' $' : number_format(($base - $n) / 1000, 3).' د.ل';
                    throw new AccountingException(sprintf('لا يمكن الصرف من «%s» بأكثر من رصيده%s. الرصيد المتاح: %s.',
                        $account->name, $asOf ? " بتاريخ {$asOf}" : '', $shown));
                }
            }
        }
    }

    private function lineFx(array $lines, int $accountId): int
    {
        $t = 0;
        foreach ($lines as $l) {
            if ($l['account_id'] === $accountId) {
                $t += Money::toMinor($l['fx_debit'] ?? 0) - Money::toMinor($l['fx_credit'] ?? 0);
            }
        }

        return $t;
    }

    /** هل الحساب صندوق نقدي؟ (تحت «الصناديق» أو «خزائن الدولار») */
    private function isCashBox(?Account $account): bool
    {
        for ($a = $account, $i = 0; $a && $i < 10; $a = $a->parent_id ? Account::find($a->parent_id) : null, $i++) {
            if (in_array($a->system_key, ['cash_lyd', 'usd_safes', 'custodies'], true)) { // العهدة كالصندوق: لا يُصرف منها أكثر من رصيدها
                return true;
            }
        }

        return false;
    }

    public function assertDateIsOpen(string $date): FiscalYear
    {
        $year = FiscalYear::forDate($date);
        if (! $year) {
            throw new AccountingException("لا توجد سنة مالية تشمل التاريخ {$date}. أضفها من الإعدادات.");
        }
        if (! $year->isOpen()) {
            throw new AccountingException("التاريخ {$date} يقع في السنة المالية {$year->name} وهي مقفلة.");
        }
        $lockedUntil = Setting::get('locked_until');
        if ($lockedUntil && $date <= $lockedUntil) {
            throw new AccountingException("الفترة حتى {$lockedUntil} مقفلة، لا يمكن الترحيل بتاريخ {$date}.");
        }

        return $year;
    }

    private function prepareLine(array $line, int $no, ?int $defaultBranch, string $date, array $options): ?array
    {
        $account = $this->resolveAccount($line);
        $debit = Money::toMinor($line['debit'] ?? 0);
        $credit = Money::toMinor($line['credit'] ?? 0);
        $fxDebit = Money::toMinor($line['fx_debit'] ?? 0);
        $fxCredit = Money::toMinor($line['fx_credit'] ?? 0);

        if (! $account && $debit === 0 && $credit === 0 && $fxDebit === 0 && $fxCredit === 0) {
            return null;
        }
        if (! $account) {
            throw new AccountingException("السطر {$no}: اختر الحساب.");
        }
        $label = "السطر {$no} ({$account->fullName()})";
        if ($account->is_group) {
            throw new AccountingException("{$label}: حساب تجميعي، لا يمكن الترحيل عليه مباشرة. اختر حساباً فرعياً.");
        }
        if (! $account->is_active) {
            throw new AccountingException("{$label}: الحساب موقوف.");
        }
        if (($options['manual'] ?? false) && ! $account->allow_manual) {
            throw new AccountingException("{$label}: هذا الحساب لا يقبل القيود اليدوية، تتم الحركة عليه من شاشاته الخاصة.");
        }
        if ($debit < 0 || $credit < 0 || $fxDebit < 0 || $fxCredit < 0) {
            throw new AccountingException("{$label}: المبالغ يجب أن تكون موجبة.");
        }

        $fxRate = null;
        $currency = null;
        if ($account->isForeign()) {
            $currency = $account->currency_code;
            $hasFx = $fxDebit > 0 || $fxCredit > 0;
            if ($hasFx) {
                if ($fxDebit > 0 && $fxCredit > 0) {
                    throw new AccountingException("{$label}: أدخل المبلغ في المدين أو الدائن فقط.");
                }
                $fxRate = $line['fx_rate'] ?? null;
                if (! $fxRate || (float) $fxRate <= 0) {
                    throw new AccountingException("{$label}: أدخل سعر الصرف.");
                }
                if (! ($options['exact'] ?? false)) {
                    // المبلغ بالدينار = المبلغ بالدولار × سعر الصرف
                    $base = Money::toMinor(Money::multiply(Money::fromMinor($fxDebit ?: $fxCredit), $fxRate));
                    $debit = $fxDebit > 0 ? $base : 0;
                    $credit = $fxCredit > 0 ? $base : 0;
                }
            } elseif (! ($options['allow_base_only'] ?? false)) {
                throw new AccountingException("{$label}: حساب بالدولار، أدخل المبلغ بالدولار وسعر الصرف.");
            }
        } elseif ($fxDebit > 0 || $fxCredit > 0) {
            throw new AccountingException("{$label}: الحساب بالدينار، لا يُدخل له مبلغ بالدولار.");
        }

        if ($debit > 0 && $credit > 0) {
            throw new AccountingException("{$label}: السطر الواحد إما مدين أو دائن، وليس الاثنين.");
        }
        if ($debit === 0 && $credit === 0) {
            throw new AccountingException("{$label}: أدخل المبلغ.");
        }

        return [
            'line_no' => $no,
            'account_id' => $account->id,
            'branch_id' => $line['branch_id'] ?? $account->branch_id ?? $defaultBranch,
            'entry_date' => $date,
            'debit' => Money::fromMinor($debit),
            'credit' => Money::fromMinor($credit),
            'currency_code' => $currency,
            'fx_rate' => $fxRate,
            'fx_debit' => Money::fromMinor($fxDebit),
            'fx_credit' => Money::fromMinor($fxCredit),
            'memo' => $line['memo'] ?? null,
        ];
    }

    private function resolveAccount(array $line): ?Account
    {
        if (isset($line['account']) && $line['account'] instanceof Account) {
            return $line['account'];
        }
        if (! empty($line['account'])) {
            return Account::query()->where('system_key', $line['account'])->orWhere('code', $line['account'])->first()
                ?? throw new AccountingException("الحساب {$line['account']} غير موجود.");
        }
        if (! empty($line['account_id'])) {
            return Account::find($line['account_id']) ?? throw new AccountingException('الحساب المحدد غير موجود.');
        }

        return null;
    }
}
