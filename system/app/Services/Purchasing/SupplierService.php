<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\JournalLine;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SupplierService
{
    public const AGING = ['0_30' => 'حتى 30 يوماً', '31_60' => '31–60', '61_90' => '61–90', 'over_90' => 'أكثر من 90'];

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
            'lines' => [$line, ['account' => 'opening_balances', ($side === 'credit' ? 'debit' : 'credit') => $base]],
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
        $asOf = Carbon::parse($asOf ?? now())->startOfDay();
        $usd = $supplier->isForeign();
        $lines = JournalLine::with('entry:id,number,reference,source_type,source_id,description,status')
            ->where('account_id', $supplier->account_id)->whereDate('entry_date', '<=', $asOf->toDateString())
            ->orderBy('entry_date')->orderBy('journal_entry_id')->get();

        $invoices = PurchaseInvoice::whereIn('id', $lines->filter(fn ($l) => in_array($l->entry->source_type, ['purchase', 'purchase_import'], true))->pluck('entry.source_id'))
            ->get(['id', 'number', 'due_date', 'supplier_ref'])->keyBy('id');
        $invoiceDue = $invoices->pluck('due_date', 'id');

        $open = [];
        $paid = 0;
        foreach ($lines as $l) {
            // القيود الملغاة (المعكوسة) وقيود عكسها يلغي بعضها بعضاً، فلا تدخل في الأعمار
            if ($l->entry->status === 'reversed' || $l->entry->source_type === 'reversal') {
                continue;
            }
            $cr = Money::toMinor($usd ? $l->fx_credit : $l->credit);
            $dr = Money::toMinor($usd ? $l->fx_debit : $l->debit);
            if ($cr > 0) {
                $e = $l->entry;
                $due = isset($invoiceDue[$e->source_id]) && in_array($e->source_type, ['purchase', 'purchase_import'], true)
                    ? Carbon::parse($invoiceDue[$e->source_id])
                    : ($e->source_type === 'purchase_cost' ? $l->entry_date->copy()->addDays($supplier->payment_days) : $l->entry_date->copy());
                $isInv = in_array($e->source_type, ['purchase', 'purchase_import'], true) && isset($invoices[$e->source_id]);
                $ref = $isInv ? $invoices[$e->source_id]->number : ($e->source_type === 'supplier_opening' ? 'رصيد افتتاحي' : ($e->reference ?: $e->number));
                $open[] = ['date' => $l->entry_date->copy(), 'due' => $due, 'ref' => $ref, 'supplier_ref' => $isInv ? $invoices[$e->source_id]->supplier_ref : null, 'desc' => $e->description, 'source_url' => $e->sourceUrl(), 'amount' => $cr, 'remaining' => $cr];
            }
            $paid += $dr;
        }
        // تطبيق المدفوعات على الأقدم أولاً
        foreach ($open as &$o) {
            $take = min($paid, $o['remaining']);
            $o['remaining'] -= $take;
            $paid -= $take;
        }
        unset($o);

        $buckets = array_fill_keys(array_keys(self::AGING), 0);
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
            $rows[] = ['date' => $o['date'], 'due' => $o['due'], 'age' => $age, 'late' => $late, 'ref' => $o['ref'], 'supplier_ref' => $o['supplier_ref'], 'desc' => $o['desc'], 'source_url' => $o['source_url'],
                'amount' => Money::fromMinor($o['amount']), 'remaining' => Money::fromMinor($o['remaining'])];
        }
        $total = array_sum($buckets) - $paid; // ما زاد من المدفوعات = رصيد مقدم للمورد

        return [
            'buckets' => array_map(fn ($v) => Money::fromMinor($v), $buckets),
            'total' => Money::fromMinor($total),
            'advance' => Money::fromMinor($paid),
            'overdue' => Money::fromMinor($overdue),
            'open' => $rows,
        ];
    }
}
