<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * سداد الموردين.
 * المورد بالدينار: من صندوق أو مصرف.
 * المورد بالدولار: من خزنة الدولار؛ يُخصم من المورد بمتوسط سعر فواتيره المفتوحة،
 * ويخرج من الخزنة بمتوسط تكلفة الدولار فيها، والفرق إلى فروقات أسعار الصرف تلقائياً.
 */
class SupplierPaymentService
{
    public function __construct(private JournalService $journal, private TreasuryService $treasury) {}

    public function pay(array $data, User $user): SupplierPayment
    {
        $date = Carbon::parse($data['payment_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $supplier = Supplier::with('account')->find($data['supplier_id'] ?? 0) ?? throw new AccountingException('اختر المورد.');
        $usd = $supplier->isForeign();
        $account = $this->treasury->assertMoneyAccount($data['pay_account_id'] ?? null, $user, $usd ? 'USD' : 'LYD');
        $method = $usd ? 'cash' : (($data['method'] ?? null) ?: (in_array($account->id, $this->treasury->bankAccountIds(), true) ? 'transfer' : 'cash'));
        if (! isset(\App\Models\PurchasePayment::METHODS[$method])) {
            throw new AccountingException('طريقة دفع غير معروفة.');
        }
        $this->treasury->assertPayMethod($method, $account);
        $data['method'] = $method;
        $data['reference'] = trim((string) ($data['reference'] ?? '')) ?: null;
        $amount = Money::toMinor($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException('أدخل مبلغ السداد.');
        }

        if ($usd) {
            $paidBase = $this->treasury->safeOutBase($account, $amount);
            $supplierBase = $this->supplierRelief($supplier, $amount, $paidBase);
        } else {
            $paidBase = $supplierBase = $amount;
        }
        $diff = $paidBase - $supplierBase; // موجب = خسارة

        return DB::transaction(function () use ($data, $date, $year, $supplier, $usd, $account, $amount, $paidBase, $supplierBase, $diff, $user) {
            $payment = SupplierPayment::create([
                'number' => sprintf('SP-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("supplier_payment.{$year->id}")),
                'payment_date' => $date, 'supplier_id' => $supplier->id, 'pay_account_id' => $account->id,
                'method' => $data['method'], 'reference' => $data['reference'],
                'currency_code' => $supplier->currency_code, 'amount' => Money::fromMinor($amount),
                'paid_base' => Money::fromMinor($paidBase), 'supplier_base' => Money::fromMinor($supplierBase), 'fx_diff' => Money::fromMinor($diff),
                'branch_id' => $account->branch_id ?? $user->branch_id, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $fx = fn ($base) => $usd ? ['fx_rate' => TreasuryService::rateOf($base, $amount)] : [];
            $lines = [
                ['account' => $supplier->account, 'debit' => Money::fromMinor($supplierBase)] + ($usd ? ['fx_debit' => Money::fromMinor($amount)] : []) + $fx($supplierBase),
                ['account' => $account, 'credit' => Money::fromMinor($paidBase)] + ($usd ? ['fx_credit' => Money::fromMinor($amount)] : []) + $fx($paidBase),
            ];
            if ($diff > 0) {
                $lines[] = ['account' => 'fx_differences', 'debit' => Money::fromMinor($diff), 'memo' => 'خسارة فروقات صرف'];
            } elseif ($diff < 0) {
                $lines[] = ['account' => 'fx_differences', 'credit' => Money::fromMinor(-$diff), 'memo' => 'ربح فروقات صرف'];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "سداد للمورد {$supplier->name} — {$payment->number} ({$payment->methodLabel()}".($payment->reference ? " {$payment->reference}" : '').')'.($payment->notes ? " — {$payment->notes}" : ''),
                'reference' => $payment->number, 'branch_id' => $payment->branch_id,
                'source_type' => 'supplier_payment', 'source_id' => $payment->id, 'lines' => $lines,
            ], ['exact' => true]);
            $payment->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('supplier.payment', "سداد {$payment->number} للمورد {$supplier->name}", $payment, ['amount' => $payment->amount]);

            return $payment;
        });
    }

    /** قيمة ما يُخصم من حساب المورد بالدينار: بمتوسط سعر رصيده، وما زاد عن رصيده (دفعة مقدمة) بسعر الخزنة */
    private function supplierRelief(Supplier $supplier, int $fx, int $paidBase): int
    {
        $bal = $this->treasury->balance($supplier->account);
        if ($bal['fx'] <= 0) {
            return $paidBase;
        }
        $covered = min($fx, $bal['fx']);
        $relief = $covered === $bal['fx'] ? $bal['base'] : (int) round($bal['base'] * $covered / $bal['fx']);
        if ($fx > $covered) {
            $relief += (int) round($paidBase * ($fx - $covered) / $fx);
        }

        return $relief;
    }
}
