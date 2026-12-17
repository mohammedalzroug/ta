<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CurrencyExchange;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * شراء الدولار من الصراف على خطوتين:
 * 1) دفع الدينار: مدين وسيط شراء العملة / دائن الصندوق.
 * 2) استلام الدولار: مدين خزنة الدولار (بالدولار، وقيمته بالدينار = ما دُفع فعلاً) / دائن الوسيط.
 */
class CurrencyExchangeService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    public function create(array $data, User $user): CurrencyExchange
    {
        $date = Carbon::parse($data['exchange_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $pay = $this->treasury->assertMoneyAccount($data['pay_account_id'] ?? null, $user, 'LYD');
        $safe = $this->treasury->assertMoneyAccount($data['safe_account_id'] ?? null, $user, 'USD');
        $usd = Money::toMinor($data['usd_amount'] ?? 0);
        $rate = (float) ($data['rate'] ?? 0);
        if ($usd <= 0 || $rate <= 0) {
            throw new AccountingException('أدخل مبلغ الدولار وسعر الشراء.');
        }
        $rate = number_format($rate, 4, '.', '');
        $lyd = Money::multiply(Money::fromMinor($usd), $rate);

        return DB::transaction(function () use ($data, $date, $year, $pay, $safe, $usd, $rate, $lyd, $user) {
            $ex = CurrencyExchange::create([
                'number' => sprintf('FX-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("fx.{$year->id}")),
                'exchange_date' => $date, 'exchanger' => $data['exchanger'] ?? null, 'pay_account_id' => $pay->id, 'safe_account_id' => $safe->id,
                'lyd_amount' => $lyd, 'usd_amount' => Money::fromMinor($usd), 'rate' => $rate, 'status' => 'pending',
                'branch_id' => $pay->branch_id ?? $user->branch_id, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "دفع دينار لشراء {$ex->usd_amount}$ — {$ex->number}".($ex->exchanger ? " — {$ex->exchanger}" : ''),
                'reference' => $ex->number, 'branch_id' => $ex->branch_id, 'source_type' => 'fx_pay', 'source_id' => $ex->id,
                'lines' => [
                    ['account' => 'fx_purchase_clearing', 'debit' => $lyd],
                    ['account' => $pay, 'credit' => $lyd],
                ],
            ]);
            $ex->update(['pay_entry_id' => $entry->id]);
            AuditLog::record('fx.pay', "شراء عملة {$ex->number}", $ex, ['usd' => $ex->usd_amount, 'rate' => $rate]);

            if (! empty($data['receive_now'])) {
                $this->receive($ex, ['received_date' => $date], $user);
            }

            return $ex->fresh();
        });
    }

    /** استلام الدولار: الكمية المستلمة فعلاً (افتراضياً المتفق عليها)، وقيمتها بالدينار = المدفوع */
    public function receive(CurrencyExchange $ex, array $data, User $user): CurrencyExchange
    {
        if ($ex->status !== 'pending') {
            throw new AccountingException('تم استلام الدولار لهذه العملية مسبقاً.');
        }
        $date = Carbon::parse($data['received_date'] ?? now())->toDateString();
        $this->journal->assertDateIsOpen($date);
        if ($date < $ex->exchange_date->toDateString()) {
            throw new AccountingException('تاريخ الاستلام قبل تاريخ الدفع.');
        }
        $usd = Money::toMinor(($data['usd_received'] ?? '') !== '' && isset($data['usd_received']) ? $data['usd_received'] : $ex->usd_amount);
        if ($usd <= 0) {
            throw new AccountingException('أدخل مبلغ الدولار المستلم.');
        }
        $lyd = Money::toMinor($ex->lyd_amount);
        $safe = Account::findOrFail($ex->safe_account_id);

        return DB::transaction(function () use ($ex, $date, $usd, $lyd, $safe, $user) {
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "استلام ".Money::fromMinor($usd)."$ من الصراف — {$ex->number}",
                'reference' => $ex->number, 'branch_id' => $ex->branch_id, 'source_type' => 'fx_receive', 'source_id' => $ex->id,
                'lines' => [
                    ['account' => $safe, 'debit' => Money::fromMinor($lyd), 'fx_debit' => Money::fromMinor($usd), 'fx_rate' => TreasuryService::rateOf($lyd, $usd)],
                    ['account' => 'fx_purchase_clearing', 'credit' => Money::fromMinor($lyd)],
                ],
            ], ['exact' => true]);
            $ex->update(['status' => 'received', 'received_date' => $date, 'usd_received' => Money::fromMinor($usd), 'receive_entry_id' => $entry->id]);
            AuditLog::record('fx.receive', "استلام دولار {$ex->number}", $ex, ['usd' => Money::fromMinor($usd)]);

            return $ex;
        });
    }
}
