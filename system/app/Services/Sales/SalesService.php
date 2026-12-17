<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\InventoryService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * فواتير المبيعات (نقطة البيع والجملة) مع الدفع المتعدد.
 * القيد: مدين طرق الدفع (صندوق، وسيط البطاقات، وسيط التحويلات، العميل) + مدين الخصم المسموح به
 *        / دائن المبيعات بالإجمالي — ومعه: مدين تكلفة البضاعة المباعة / دائن مخزون الفرع.
 */
class SalesService
{
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury, private CustomerService $customers) {}

    /**
     * @param array{invoice_date?:string, warehouse_id:int, customer_id?:int|null, customer_name?:string|null, customer_phone?:string|null,
     *   currency_code?:string, fx_rate?:mixed, discount?:mixed, due_date?:string|null, notes?:string|null,
     *   lines:list<array{item_id:int, qty:mixed, unit_price?:mixed, imei?:string|null}>,
     *   payments:list<array{method:string, amount:mixed, account_id?:int|null, reference?:string|null}>} $data
     */
    public function post(string $kind, array $data, User $user): SalesInvoice
    {
        if (! isset(SalesInvoice::KINDS[$kind])) {
            throw new AccountingException('نوع فاتورة غير معروف.');
        }
        $date = Carbon::parse($data['invoice_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $wh = Warehouse::allowedFor($user)->find($data['warehouse_id'] ?? null) ?? throw new AccountingException('اختر مستودعاً ضمن صلاحياتك.');
        if (! $wh->is_active) {
            throw new AccountingException("المستودع {$wh->name} موقوف.");
        }
        $currency = $kind === 'wholesale' && ($data['currency_code'] ?? 'LYD') === 'USD' ? 'USD' : 'LYD';
        $usd = $currency === 'USD';
        $rate = $usd ? $this->rate($data['fx_rate'] ?? null, $date) : '1';
        $canPrice = $user->can('sales.price_edit');
        if ($usd && ! $canPrice) {
            throw new AccountingException('البيع بالدولار يحتاج صلاحية تعديل الأسعار.');
        }

        $customer = null;
        if (! empty($data['customer_id'])) {
            $customer = Customer::with('account')->find($data['customer_id']) ?? throw new AccountingException('العميل غير موجود.');
            if (! $customer->is_active) {
                throw new AccountingException("العميل {$customer->name} موقوف.");
            }
        }

        // الأسطر
        $lines = [];
        foreach ($data['lines'] ?? [] as $l) {
            if (empty($l['item_id'])) {
                continue;
            }
            $item = Item::find($l['item_id']) ?? throw new AccountingException('صنف غير موجود.');
            $q = $l['qty'] ?? null;
            if (! is_numeric($q) || (int) $q != $q || (int) $q <= 0) {
                throw new AccountingException("الكمية للصنف «{$item->name}» يجب أن تكون عدداً صحيحاً أكبر من صفر.");
            }
            $default = $kind === 'wholesale' && $item->wholesale_price ? $item->wholesale_price : $item->sale_price;
            $price = $canPrice && isset($l['unit_price']) && $l['unit_price'] !== '' ? Money::toMinor($l['unit_price']) : Money::toMinor($default ?? 0);
            if ($price < 0) {
                throw new AccountingException("سعر «{$item->name}» لا يمكن أن يكون سالباً.");
            }
            $lines[] = ['item' => $item, 'qty' => (int) $q, 'unit' => $price, 'total' => $price * (int) $q, 'imei' => ($l['imei'] ?? null) ?: null];
        }
        if (! $lines) {
            throw new AccountingException('أضف صنفاً واحداً على الأقل.');
        }
        $subtotal = array_sum(array_column($lines, 'total'));
        $discount = Money::toMinor($data['discount'] ?? 0);
        if ($discount !== 0 && ! $canPrice) {
            throw new AccountingException('الخصم يحتاج صلاحية تعديل الأسعار والخصم.');
        }
        if ($discount < 0 || $discount > $subtotal) {
            throw new AccountingException('الخصم غير صحيح.');
        }
        $total = $subtotal - $discount;
        if ($total <= 0) {
            throw new AccountingException('قيمة الفاتورة صفر.');
        }
        $toBase = fn (int $v) => $usd ? Money::toMinor(Money::multiply(Money::fromMinor($v), $rate)) : $v;
        $totalBase = $toBase($total);
        $discountBase = $toBase($discount);

        // توزيع الخصم على الأسطر حسب قيمتها (للمرتجعات وتقرير الربح)
        $left = $discount;
        $baseLeft = $totalBase;
        foreach ($lines as $i => &$l) {
            $last = $i === array_key_last($lines);
            $share = $last ? $left : (int) round($discount * $l['total'] / $subtotal);
            $left -= $share;
            $l['net'] = $l['total'] - $share;
            $l['base'] = $last ? $baseLeft : $toBase($l['net']);
            $baseLeft -= $l['base'];
        }
        unset($l);

        // الدفعات
        $payments = [];
        $credit = 0;
        foreach ($data['payments'] ?? [] as $p) {
            $amount = Money::toMinor($p['amount'] ?? 0);
            if ($amount === 0) {
                continue;
            }
            if ($amount < 0) {
                throw new AccountingException('مبلغ دفع سالب.');
            }
            $method = $p['method'] ?? '';
            $account = match ($method) {
                'cash' => $this->treasury->assertMoneyAccount($p['account_id'] ?? null, $user, $currency),
                'card', 'transfer' => $usd ? throw new AccountingException('البطاقة والتحويل للبيع بالدينار فقط.')
                    : Account::bySystemKey($method === 'card' ? 'card_clearing' : 'transfer_clearing'),
                'credit' => null,
                default => throw new AccountingException('طريقة دفع غير معروفة.'),
            };
            if ($method === 'credit') {
                $credit += $amount;
            }
            $ref = in_array($method, ['card', 'transfer'], true) ? mb_substr(trim((string) ($p['reference'] ?? '')), 0, 60) : '';
            $payments[] = ['method' => $method, 'account' => $account, 'amount' => $amount, 'reference' => $ref !== '' ? $ref : null];
        }
        $paid = array_sum(array_column($payments, 'amount'));
        if ($paid !== $total) {
            throw new AccountingException('مجموع الدفعات ('.Money::format(Money::fromMinor($paid)).') لا يساوي قيمة الفاتورة ('.Money::format(Money::fromMinor($total)).').');
        }
        if ($credit > 0) {
            if (! $customer) {
                throw new AccountingException('البيع الآجل يتطلب اختيار العميل.');
            }
            if ($customer->currency_code !== $currency) {
                throw new AccountingException("حساب العميل {$customer->name} ".($customer->isForeign() ? 'بالدولار' : 'بالدينار').'، والفاتورة '.($usd ? 'بالدولار' : 'بالدينار').'.');
            }
            $this->customers->assertCredit($customer, $credit, $user);
        }
        $baseLeft = $totalBase;
        foreach ($payments as $i => &$p) {
            $p['base'] = $i === array_key_last($payments) ? $baseLeft : $toBase($p['amount']);
            $baseLeft -= $p['base'];
        }
        unset($p);

        return DB::transaction(function () use ($kind, $data, $date, $year, $wh, $currency, $usd, $rate, $customer, $lines, $subtotal, $discount, $total, $totalBase, $discountBase, $payments, $credit, $user) {
            $due = $credit > 0 ? (($data['due_date'] ?? null) ?: Carbon::parse($date)->addDays($customer->payment_days)->toDateString()) : null;
            $inv = SalesInvoice::create([
                'number' => sprintf('%s-%s-%05d', SalesInvoice::KINDS[$kind][1], $year->start_date->format('Y'), NumberSequence::next("sale.{$kind}.{$year->id}")),
                'kind' => $kind, 'status' => 'posted', 'invoice_date' => $date, 'due_date' => $due,
                'customer_id' => $customer?->id, 'customer_name' => $customer ? null : (trim((string) ($data['customer_name'] ?? '')) ?: null),
                'customer_phone' => $customer ? null : (trim((string) ($data['customer_phone'] ?? '')) ?: null),
                'currency_code' => $currency, 'fx_rate' => $rate, 'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id,
                'subtotal' => Money::fromMinor($subtotal), 'discount' => Money::fromMinor($discount), 'total' => Money::fromMinor($total),
                'total_base' => Money::fromMinor($totalBase), 'credit_amount' => Money::fromMinor($credit),
                'seller_id' => $user->id, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);

            $cost = 0;
            foreach ($lines as $l) {
                $costs = $this->inventory->issue($l['item'], $wh, $l['qty'], $date, 'sale', 'sales_invoice', $inv->id, [
                    'document_number' => $inv->number, 'party_type' => $customer ? 'customer' : null, 'party_id' => $customer?->id,
                    'party_name' => $inv->partyName(), 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
                ]);
                $lineCost = InventoryService::official($costs, $date);
                $cost += $lineCost;
                $inv->lines()->create([
                    'item_id' => $l['item']->id, 'qty' => $l['qty'], 'unit_price' => Money::fromMinor($l['unit']),
                    'line_total' => Money::fromMinor($l['total']), 'net_total' => Money::fromMinor($l['net']), 'line_base' => Money::fromMinor($l['base']),
                    'unit_cost' => Money::fromMinor((int) round($lineCost / $l['qty'])), 'cost_total' => Money::fromMinor($lineCost), 'imei' => $l['imei'],
                ]);
            }
            foreach ($payments as $p) {
                $inv->payments()->create(['method' => $p['method'], 'account_id' => $p['account']?->id ?? ($p['method'] === 'credit' ? $customer->account_id : null), 'reference' => $p['reference'],
                    'amount' => Money::fromMinor($p['amount']), 'amount_base' => Money::fromMinor($p['base'])]);
            }

            $journal = [];
            foreach ($payments as $p) {
                $acc = $p['method'] === 'credit' ? $customer->account : $p['account'];
                $journal[] = ['account' => $acc, 'debit' => Money::fromMinor($p['base']), 'memo' => SalesInvoice::METHODS[$p['method']].($p['reference'] ? ' — '.$p['reference'] : '')]
                    + ($usd ? ['fx_debit' => Money::fromMinor($p['amount']), 'fx_rate' => $rate] : []);
            }
            if ($discountBase > 0) {
                $journal[] = ['account' => 'sales_discount', 'debit' => Money::fromMinor($discountBase)];
            }
            $journal[] = ['account' => $kind === 'wholesale' ? 'sales_wholesale' : 'sales_retail', 'credit' => Money::fromMinor($totalBase + $discountBase)];
            if ($cost > 0) {
                $journal[] = ['account' => 'cogs', 'debit' => Money::fromMinor($cost)];
                $journal[] = ['account' => "inventory.branch.{$wh->branch_id}", 'credit' => Money::fromMinor($cost)];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "{$inv->kindLabel()} {$inv->number} — {$inv->partyName()}".($credit > 0 ? ($credit === $total ? ' (آجل)' : ' (جزء آجل)') : ''),
                'reference' => $inv->number, 'branch_id' => $wh->branch_id, 'source_type' => 'sale', 'source_id' => $inv->id, 'lines' => $journal,
            ], ['exact' => true]);
            $inv->update(['cost_total' => Money::fromMinor($cost), 'journal_entry_id' => $entry->id]);
            AuditLog::record('sale.post', "{$inv->kindLabel()} {$inv->number}", $inv, ['total' => $inv->total, 'currency' => $currency]);

            return $inv->load('lines.item', 'payments');
        });
    }

    private function rate($rate, string $date): string
    {
        $rate = ($rate !== null && $rate !== '') ? $rate : ExchangeRate::rateFor('USD', $date);
        if (! $rate || ! is_numeric($rate) || (float) $rate <= 0) {
            throw new AccountingException("لا يوجد سعر صرف للدولار بتاريخ {$date}، أدخله.");
        }

        return number_format((float) $rate, 4, '.', '');
    }
}
