<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PartyAging;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(private AccountService $accounts, private JournalService $journal, private TreasuryService $treasury) {}

    /** إضافة عميل مع حسابه تحت "العملاء"، ورصيده الافتتاحي إن وُجد */
    public function create(array $data): Customer
    {
        $currency = ($data['currency_code'] ?? 'LYD') === 'USD' ? 'USD' : 'LYD';
        if (trim((string) ($data['phone'] ?? '')) === '') {
            throw new AccountingException('رقم هاتف العميل إلزامي.');
        }

        return DB::transaction(function () use ($data, $currency) {
            $code = Customer::nextCode();
            $account = $this->accounts->create([
                'parent_id' => Account::bySystemKey('customers')->id,
                'name' => $data['name'],
                'currency_code' => $currency === 'USD' ? 'USD' : null,
                'system_key' => 'customer.'.$code,
                'is_system' => true,
                'allow_manual' => true,
            ]);
            $customer = Customer::create([
                'code' => $code, 'name' => $data['name'], 'phone' => $data['phone'], 'currency_code' => $currency,
                'account_id' => $account->id, 'payment_days' => (int) ($data['payment_days'] ?? 30),
                'credit_limit' => $this->limit($data['credit_limit'] ?? null),
                'address' => $data['address'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            AuditLog::record('customer.create', "إضافة العميل {$customer->name}", $customer);

            if (Money::toMinor($data['opening_balance'] ?? 0) !== 0) {
                $this->postOpening($customer, $data);
            }

            return $customer;
        });
    }

    public function update(Customer $customer, array $data): Customer
    {
        $fields = array_intersect_key($data, array_flip(['name', 'phone', 'payment_days', 'address', 'notes', 'is_active']));
        if (array_key_exists('credit_limit', $data)) {
            $fields['credit_limit'] = $this->limit($data['credit_limit']);
        }
        $customer->update($fields);
        $customer->account->update(['name' => $customer->name, 'is_active' => $customer->is_active]);
        AuditLog::record('customer.update', "تعديل العميل {$customer->name}", $customer);

        return $customer;
    }

    /** رصيد افتتاحي: موجب = دين على العميل (مدين)، سالب = دفعة مقدمة منه */
    private function postOpening(Customer $customer, array $data): void
    {
        $date = $data['opening_date'] ?? now()->toDateString();
        $minor = Money::toMinor($data['opening_balance']);
        $amount = Money::fromMinor(abs($minor));
        $side = $minor > 0 ? 'debit' : 'credit';
        $line = ['account' => $customer->account, $side => $amount];
        $base = $amount;
        if ($customer->isForeign()) {
            $rate = ($data['opening_rate'] ?? null) ?: ExchangeRate::rateFor('USD', $date);
            if (! $rate) {
                throw new AccountingException('أدخل سعر صرف الرصيد الافتتاحي بالدولار.');
            }
            $line = ['account' => $customer->account, 'fx_'.$side => $amount, 'fx_rate' => $rate];
            $base = Money::multiply($amount, $rate);
        }
        $this->journal->post([
            'entry_date' => $date,
            'description' => "رصيد افتتاحي للعميل {$customer->name}",
            'source_type' => 'customer_opening',
            'source_id' => $customer->id,
            'lines' => [$line, ['account' => \App\Support\OpeningCounter::key(), ($side === 'debit' ? 'credit' : 'debit') => $base]],
        ]);
    }

    /** رصيد العميل (موجب = دين عليه) بعملته وبالدينار */
    public function balance(Customer $customer, ?string $to = null): array
    {
        $b = $this->treasury->balance($customer->account, $to);

        return ['amount' => Money::fromMinor($customer->isForeign() ? $b['fx'] : $b['base']), 'base' => Money::fromMinor($b['base'])];
    }

    public function aging(Customer $customer, ?string $asOf = null): array
    {
        return PartyAging::compute($customer->account, $customer->isForeign(), 'debit', $customer->payment_days,
            ['sale' => [SalesInvoice::class, null]], [], $asOf, ['customer_opening' => 'رصيد افتتاحي']);
    }

    /**
     * فحص البيع الآجل: سقف الدين، والدين المتأخر أكثر من 90 يوماً. يتجاوزه من يملك صلاحية التجاوز.
     *
     * @param  int  $add  المبلغ الآجل الجديد بعملة العميل (بالوحدات الصغرى)
     */
    public function assertCredit(Customer $customer, int $add, User $user): void
    {
        if ($user->can('sales.credit_override')) {
            return;
        }
        $aging = $this->aging($customer);
        if (Money::toMinor($aging['buckets']['over_90']) > 0) {
            throw new AccountingException("العميل {$customer->name} عليه دين متأخر أكثر من 90 يوماً (".money($aging['buckets']['over_90'], $customer->currency_code).'). البيع الآجل يحتاج موافقة المدير.');
        }
        if ($customer->credit_limit !== null && Money::toMinor($customer->credit_limit) > 0) {
            $after = Money::toMinor($this->balance($customer)['amount']) + $add;
            if ($after > Money::toMinor($customer->credit_limit)) {
                throw new AccountingException("تجاوز سقف دين العميل {$customer->name}: السقف ".money($customer->credit_limit, $customer->currency_code)
                    .' والرصيد بعد الفاتورة '.money(Money::fromMinor($after), $customer->currency_code).'.');
            }
        }
    }

    private function limit($v): ?string
    {
        return ($v === null || $v === '' || Money::toMinor($v) <= 0) ? null : Money::normalize($v);
    }
}
