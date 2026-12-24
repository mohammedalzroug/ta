<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PartyAging;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SupplierService
{
    public const AGING = PartyAging::BUCKETS;

    public function __construct(private AccountService $accounts, private JournalService $journal, private TreasuryService $treasury) {}

    /** إضافة مورد مع حسابه في دليل الحسابات، ورصيده الافتتاحي إن وُجد */
    public function create(array $data): Supplier
    {
        $currency = ($data['currency_code'] ?? 'LYD') === 'USD' ? 'USD' : 'LYD';

        return DB::transaction(function () use ($data, $currency) {
            $code = Supplier::nextCode();
            $account = $this->accounts->create([
                'parent_id' => Account::bySystemKey($currency === 'USD' ? 'foreign_suppliers' : 'local_suppliers')->id,
                'name' => $data['name'],
                'currency_code' => $currency === 'USD' ? 'USD' : null,
                'system_key' => 'supplier.'.$code,
                'is_system' => true,
                'allow_manual' => true,
            ]);
            $supplier = Supplier::create([
                'code' => $code, 'name' => $data['name'], 'phone' => $data['phone'], 'currency_code' => $currency,
                'account_id' => $account->id, 'payment_days' => (int) ($data['payment_days'] ?? 30),
                'address' => $data['address'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            AuditLog::record('supplier.create', "إضافة المورد {$supplier->name}", $supplier);

            if (Money::toMinor($data['opening_balance'] ?? 0) !== 0) {
                $this->postOpening($supplier, $data);
            }

            return $supplier;
        });
    }

    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->update(array_intersect_key($data, array_flip(['name', 'phone', 'payment_days', 'address', 'notes', 'is_active'])));
        $supplier->account->update(['name' => $supplier->name, 'is_active' => $supplier->is_active]);
        AuditLog::record('supplier.update', "تعديل المورد {$supplier->name}", $supplier);

        return $supplier;
    }

    /** رصيد افتتاحي: موجب = علينا للمورد (دائن)، سالب = دفعة مقدمة له */
    private function postOpening(Supplier $supplier, array $data): void
    {
        $date = $data['opening_date'] ?? now()->toDateString();
        $minor = Money::toMinor($data['opening_balance']);
        $amount = Money::fromMinor(abs($minor));
        $side = $minor > 0 ? 'credit' : 'debit';
        $line = ['account' => $supplier->account, $side => $amount];
        $base = $amount;
        if ($supplier->isForeign()) {
            $rate = ($data['opening_rate'] ?? null) ?: ExchangeRate::rateFor('USD', $date);
            if (! $rate) {
                throw new AccountingException('أدخل سعر صرف الرصيد الافتتاحي بالدولار.');
            }
            $line = ['account' => $supplier->account, 'fx_'.$side => $amount, 'fx_rate' => $rate];
            $base = Money::multiply($amount, $rate);
        }
        $entry = $this->journal->post([
            'entry_date' => $date,
            'description' => "رصيد افتتاحي للمورد {$supplier->name}",
            'source_type' => 'supplier_opening',
            'source_id' => $supplier->id,
            'lines' => [$line, ['account' => \App\Support\OpeningCounter::key(), ($side === 'credit' ? 'debit' : 'credit') => $base]],
        ]);
        AuditLog::record('supplier.opening', "رصيد افتتاحي للمورد {$supplier->name}", $supplier, ['entry' => $entry->number]);
    }

    /**
     * رصيد المورد (موجب = علينا له): بعملته وبالدينار
     *
     * @return array{amount:string, base:string}
     */
    public function balance(Supplier $supplier, ?string $to = null): array
    {
        $b = $this->treasury->balance($supplier->account, $to);

        return ['amount' => Money::fromMinor($supplier->isForeign() ? $b['fx'] : $b['base']), 'base' => Money::fromMinor($b['base'])];
    }

    /**
     * أعمار ديون المورد بطريقة الوارد أولاً: السداد يُطبَّق على أقدم الفواتير.
     * الأعمار من تاريخ الفاتورة، و"المتأخر" ما تجاوز تاريخ استحقاقه.
     *
     * @return array{buckets:array<string,string>, total:string, overdue:string, open:list<array>}
     */
    public function aging(Supplier $supplier, ?string $asOf = null): array
    {
        return PartyAging::compute($supplier->account, $supplier->isForeign(), 'credit', $supplier->payment_days,
            ['purchase' => [PurchaseInvoice::class, 'supplier_ref'], 'purchase_import' => [PurchaseInvoice::class, 'supplier_ref']],
            ['purchase_cost'], $asOf, ['supplier_opening' => 'رصيد افتتاحي']);
    }
}
