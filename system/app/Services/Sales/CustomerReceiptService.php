<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\ExchangeRate;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * القبض من العملاء.
 * عميل بالدينار: إلى صندوق أو مصرف.
 * عميل بالدولار: إلى خزنة الدولار بسعر يوم القبض؛ يُخصم من العميل بمتوسط سعر ديونه، والفرق إلى فروقات الصرف.
 */
class CustomerReceiptService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    public function receive(array $data, User $user): CustomerReceipt
    {
        $date = Carbon::parse($data['receipt_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $customer = Customer::with('account')->find($data['customer_id'] ?? 0) ?? throw new AccountingException('اختر العميل.');
        $usd = $customer->isForeign();
        $account = $this->treasury->assertMoneyAccount($data['account_id'] ?? null, $user, $usd ? 'USD' : 'LYD');
        // النقد المقبوض أثناء وردية الكاشير يدخل خزينته
        if (! $usd && ($open = \App\Models\Shift::openFor($user)) && \App\Services\Finance\CashBoxService::isCashBox($account)) {
            $account = $open->cashAccount;
        }
        $amount = Money::toMinor($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException('أدخل المبلغ المقبوض.');
        }
        $rate = '1';
        if ($usd) {
            $rate = ($data['fx_rate'] ?? null) ?: ExchangeRate::rateFor('USD', $date);
            if (! $rate || (float) $rate <= 0) {
                throw new AccountingException("لا يوجد سعر صرف للدولار بتاريخ {$date}، أدخله.");
            }
            $rate = number_format((float) $rate, 4, '.', '');
            $receivedBase = Money::toMinor(Money::multiply(Money::fromMinor($amount), $rate));
            $customerBase = $this->relief($customer, $amount, $receivedBase);
        } else {
            $receivedBase = $customerBase = $amount;
        }
        $diff = $customerBase - $receivedBase; // موجب = خسارة

        return DB::transaction(function () use ($data, $date, $year, $customer, $usd, $account, $amount, $rate, $receivedBase, $customerBase, $diff, $user) {
            $r = CustomerReceipt::create([
                'number' => sprintf('RC-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("customer_receipt.{$year->id}")),
                'receipt_date' => $date, 'customer_id' => $customer->id, 'account_id' => $account->id, 'currency_code' => $customer->currency_code,
                'amount' => Money::fromMinor($amount), 'fx_rate' => $rate, 'received_base' => Money::fromMinor($receivedBase),
                'customer_base' => Money::fromMinor($customerBase), 'fx_diff' => Money::fromMinor($diff),
                'branch_id' => $account->branch_id ?? $user->branch_id, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id, 'shift_id' => \App\Models\Shift::openFor($user)?->id,
            ]);
            $fx = fn ($base) => $usd ? ['fx_rate' => TreasuryService::rateOf($base, $amount)] : [];
            $lines = [
                ['account' => $account, 'debit' => Money::fromMinor($receivedBase)] + ($usd ? ['fx_debit' => Money::fromMinor($amount)] : []) + $fx($receivedBase),
                ['account' => $customer->account, 'credit' => Money::fromMinor($customerBase)] + ($usd ? ['fx_credit' => Money::fromMinor($amount)] : []) + $fx($customerBase),
            ];
            if ($diff > 0) {
                $lines[] = ['account' => 'fx_differences', 'debit' => Money::fromMinor($diff), 'memo' => 'خسارة فروقات صرف'];
            } elseif ($diff < 0) {
                $lines[] = ['account' => 'fx_differences', 'credit' => Money::fromMinor(-$diff), 'memo' => 'ربح فروقات صرف'];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "قبض من العميل {$customer->name} — {$r->number}".($r->notes ? " — {$r->notes}" : ''),
                'reference' => $r->number, 'branch_id' => $r->branch_id,
                'source_type' => 'customer_receipt', 'source_id' => $r->id, 'lines' => $lines,
            ], ['exact' => true]);
            $r->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('customer.receipt', "قبض {$r->number} من العميل {$customer->name}", $r, ['amount' => $r->amount]);

            return $r;
        });
    }

    /** ما يُخصم من العميل بالدينار: بمتوسط سعر رصيده، وما زاد عنه (دفعة مقدمة) بسعر القبض */
    private function relief(Customer $customer, int $fx, int $receivedBase): int
    {
        $bal = $this->treasury->balance($customer->account);
        if ($bal['fx'] <= 0) {
            return $receivedBase;
        }
        $covered = min($fx, $bal['fx']);
        $relief = $covered === $bal['fx'] ? $bal['base'] : (int) round($bal['base'] * $covered / $bal['fx']);
        if ($fx > $covered) {
            $relief += (int) round($receivedBase * ($fx - $covered) / $fx);
        }

        return $relief;
    }
}
