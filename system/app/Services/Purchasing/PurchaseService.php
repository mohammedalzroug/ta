<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\PurchaseCost;
use App\Models\PurchaseInvoice;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\InventoryService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * فواتير المشتريات:
 * - محلية بالدينار (نقداً أو آجل) تدخل المخزون فوراً، مع تكاليف شحن اختيارية.
 * - استيراد بالدولار: مجمّدة في "بضاعة في الطريق"، تُضاف لها تكاليف الشحن، ثم تُستلم
 *   فتُوزَّع التكاليف على القطع حسب الكمية وتدخل المخزون بالدينار.
 */
class PurchaseService
{
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury) {}

    /**
     * @param array{invoice_date:string, warehouse_id:int, payment_type:string, supplier_id?:int|null, pay_account_id?:int|null,
     *   due_date?:string|null, supplier_ref?:string|null, notes?:string|null,
     *   lines:list<array{item_id:int, qty:mixed, unit_price:mixed, sale_price?:mixed, imei?:string|null}>,
     *   costs?:list<array{description:string, amount:mixed, pay_account_id?:int|null, supplier_id?:int|null}>} $data
     */
    public function postLocal(array $data, User $user): PurchaseInvoice
    {
        $date = Carbon::parse($data['invoice_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $wh = $this->warehouse($data['warehouse_id'] ?? null, $user);
        $credit = ($data['payment_type'] ?? 'cash') === 'credit';
        $supplier = $this->supplier($data['supplier_id'] ?? null, 'LYD', $credit);
        $due = $credit ? (($data['due_date'] ?? null) ?: Carbon::parse($date)->addDays($supplier->payment_days)->toDateString()) : null;
        if ($due && $due < $date) {
            throw new AccountingException('تاريخ الاستحقاق قبل تاريخ الفاتورة.');
        }
        $lines = $this->lines($data['lines'] ?? [], 'LYD', '1');
        $costs = array_map(fn ($c) => $this->costLine($c + ['currency_code' => 'LYD'], $date, $user), $this->filledCosts($data['costs'] ?? []));
        $subtotal = array_sum(array_column($lines, 'base'));
        $payments = $credit ? [] : $this->payments($data, $subtotal, $user);
        $payAccount = $payments[0]['account'] ?? null;

        return DB::transaction(function () use ($data, $date, $year, $wh, $credit, $supplier, $payAccount, $payments, $due, $lines, $costs, $subtotal, $user) {
            $costsBase = array_sum(array_column($costs, 'base'));
            $inv = PurchaseInvoice::create([
                'number' => $this->number('local', $year),
                'kind' => 'local', 'status' => 'posted', 'invoice_date' => $date, 'due_date' => $due,
                'supplier_id' => $supplier?->id, 'supplier_ref' => $data['supplier_ref'] ?? null,
                'payment_type' => $credit ? 'credit' : 'cash', 'pay_account_id' => $payAccount?->id,
                'currency_code' => 'LYD', 'fx_rate' => 1, 'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id,
                'subtotal' => Money::fromMinor($subtotal), 'subtotal_base' => Money::fromMinor($subtotal),
                'costs_base' => Money::fromMinor($costsBase), 'total_cost' => Money::fromMinor($subtotal + $costsBase),
                'received_date' => $date, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $this->stockIn($inv, $lines, $costsBase, $wh, $date, 'purchase');

            $journal = [['account' => "inventory.branch.{$wh->branch_id}", 'debit' => Money::fromMinor($subtotal + $costsBase)]];
            if ($credit) {
                $journal[] = ['account' => $supplier->account, 'credit' => Money::fromMinor($subtotal)];
            }
            foreach ($payments as $p) {
                $journal[] = ['account' => $p['account'], 'credit' => Money::fromMinor($p['amount']),
                    'memo' => PurchasePayment::METHODS[$p['method']].($p['reference'] ? " — {$p['reference']}" : '')];
                $inv->payments()->create(['method' => $p['method'], 'account_id' => $p['account']->id,
                    'amount' => Money::fromMinor($p['amount']), 'reference' => $p['reference']]);
            }
            foreach ($costs as $c) {
                $journal[] = $c['journal'] + ['memo' => $c['description']];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "فاتورة مشتريات محلية {$inv->number} — {$inv->partyName()}".($credit ? ' (آجل)' : ' (نقداً)'),
                'reference' => $inv->supplier_ref ?: $inv->number,
                'branch_id' => $wh->branch_id, 'source_type' => 'purchase', 'source_id' => $inv->id, 'lines' => $journal,
            ], ['exact' => true]);
            foreach ($costs as $c) {
                $inv->costs()->create($c['row'] + ['cost_date' => $date, 'journal_entry_id' => $entry->id, 'created_by' => $user->id]);
            }
            $inv->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('purchase.local', "فاتورة مشتريات محلية {$inv->number}", $inv, ['total' => $inv->total_cost]);

            return $inv->load('lines.item', 'costs');
        });
    }

    /**
     * دفعات الفاتورة النقدية: صف واحد أو أكثر (نقداً من صندوق / بطاقة / تحويل مصرفي من مصرف)،
     * ومجموعها يساوي قيمة البضاعة. الصف الوحيد بلا مبلغ يأخذ القيمة كاملة.
     * للتوافق: pay_account_id وحده = دفعة نقدية واحدة بالقيمة كاملة.
     *
     * @return list<array{method:string, account:\App\Models\Account, amount:int, reference:?string}>
     */
    private function payments(array $data, int $subtotal, User $user): array
    {
        $rows = array_values(array_filter($data['payments'] ?? [], fn ($r) => filled($r['account_id'] ?? null) || filled($r['amount'] ?? null)));
        if (! $rows) {
            $rows = [['method' => null, 'account_id' => $data['pay_account_id'] ?? null, 'amount' => null]];
        }
        $banks = $this->treasury->bankAccountIds();
        $out = [];
        foreach ($rows as $r) {
            // من عهدة: تُسوّى العهدة بقيمة البضاعة (ولا يُصرف منها أكثر من رصيدها)
            $account = ($r['method'] ?? null) === 'custody'
                ? app(\App\Services\Finance\CustodyService::class)->assertCustody($r['account_id'] ?? null, $user)
                : $this->treasury->assertMoneyAccount($r['account_id'] ?? null, $user, 'LYD');
            $method = ($r['method'] ?? null) ?: (in_array($account->id, $banks, true) ? 'transfer' : 'cash');
            if (! isset(PurchasePayment::METHODS[$method])) {
                throw new AccountingException('طريقة دفع غير معروفة.');
            }
            $this->treasury->assertPayMethod($method, $account);
            $amount = count($rows) === 1 && blank($r['amount'] ?? null) ? $subtotal : Money::toMinor($r['amount'] ?? 0);
            if ($amount <= 0) {
                throw new AccountingException('أدخل مبلغ كل دفعة، أو احذف الصف الفارغ.');
            }
            $out[] = ['method' => $method, 'account' => $account, 'amount' => $amount, 'reference' => trim((string) ($r['reference'] ?? '')) ?: null];
        }
        $paid = array_sum(array_column($out, 'amount'));
        if ($paid !== $subtotal) {
            throw new AccountingException(sprintf('مجموع الدفعات %s لا يساوي قيمة الفاتورة %s (الفرق %s).',
                Money::format(Money::fromMinor($paid)), Money::format(Money::fromMinor($subtotal)), Money::format(Money::fromMinor($subtotal - $paid))));
        }

        return $out;
    }

    /** فاتورة استيراد بالدولار: مدين بضاعة في الطريق / دائن المورد الخارجي بسعر اليوم */
    public function createImport(array $data, User $user): PurchaseInvoice
    {
        $date = Carbon::parse($data['invoice_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $wh = $this->warehouse($data['warehouse_id'] ?? null, $user);
        $supplier = $this->supplier($data['supplier_id'] ?? null, 'USD', true);
        $rate = $this->rate($data['fx_rate'] ?? null, $date);
        $due = ($data['due_date'] ?? null) ?: Carbon::parse($date)->addDays($supplier->payment_days)->toDateString();
        $lines = $this->lines($data['lines'] ?? [], 'USD', $rate);

        return DB::transaction(function () use ($data, $date, $year, $wh, $supplier, $rate, $due, $lines, $user) {
            $fx = array_sum(array_column($lines, 'total'));
            $base = array_sum(array_column($lines, 'base'));
            $inv = PurchaseInvoice::create([
                'number' => $this->number('import', $year),
                'kind' => 'import', 'status' => 'in_transit', 'invoice_date' => $date, 'due_date' => $due,
                'supplier_id' => $supplier->id, 'supplier_ref' => $data['supplier_ref'] ?? null, 'payment_type' => 'credit',
                'currency_code' => 'USD', 'fx_rate' => $rate, 'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id,
                'subtotal' => Money::fromMinor($fx), 'subtotal_base' => Money::fromMinor($base),
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            foreach ($lines as $l) {
                $inv->lines()->create([
                    'item_id' => $l['item']->id, 'qty' => $l['qty'], 'unit_price' => Money::fromMinor($l['unit']),
                    'line_total' => Money::fromMinor($l['total']), 'line_base' => Money::fromMinor($l['base']), 'imei' => $l['imei'],
                ]);
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "فاتورة استيراد {$inv->number} — {$supplier->name} (بضاعة في الطريق)",
                'reference' => $inv->supplier_ref ?: $inv->number,
                'branch_id' => $wh->branch_id, 'source_type' => 'purchase_import', 'source_id' => $inv->id,
                'lines' => [
                    ['account' => 'goods_in_transit', 'debit' => Money::fromMinor($base)],
                    ['account' => $supplier->account, 'credit' => Money::fromMinor($base), 'fx_credit' => Money::fromMinor($fx), 'fx_rate' => $rate],
                ],
            ], ['exact' => true]);
            $inv->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('purchase.import', "فاتورة استيراد {$inv->number}", $inv, ['usd' => $inv->subtotal, 'rate' => $rate]);

            return $inv->load('lines.item');
        });
    }

    /** إضافة تكلفة شحن (شحن، جمرك، تخليص...) لفاتورة استيراد في الطريق: مدين بضاعة في الطريق */
    public function addCost(PurchaseInvoice $inv, array $data, User $user): PurchaseCost
    {
        if (! $inv->isImport() || ! $inv->inTransit()) {
            throw new AccountingException('تُضاف تكاليف الشحن لفاتورة استيراد ما زالت في الطريق فقط.');
        }
        $date = Carbon::parse($data['cost_date'] ?? now())->toDateString();
        $this->journal->assertDateIsOpen($date);
        if ($date < $inv->invoice_date->toDateString()) {
            throw new AccountingException('تاريخ التكلفة قبل تاريخ الفاتورة.');
        }
        $c = $this->costLine($data, $date, $user);

        return DB::transaction(function () use ($inv, $c, $date, $user) {
            $cost = $inv->costs()->create($c['row'] + ['cost_date' => $date, 'created_by' => $user->id]);
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "{$c['description']} — فاتورة استيراد {$inv->number}",
                'reference' => $inv->number, 'branch_id' => $inv->branch_id,
                'source_type' => 'purchase_cost', 'source_id' => $cost->id,
                'lines' => [['account' => 'goods_in_transit', 'debit' => Money::fromMinor($c['base'])], $c['journal']],
            ], ['exact' => true]);
            $cost->update(['journal_entry_id' => $entry->id]);
            $inv->update(['costs_base' => Money::fromMinor(Money::toMinor($inv->costs_base) + $c['base'])]);
            AuditLog::record('purchase.cost', "تكلفة شحن على {$inv->number}: {$c['description']}", $inv, ['base' => Money::fromMinor($c['base'])]);

            return $cost;
        });
    }

    /**
     * استلام البضاعة المستوردة: توزيع تكاليف الشحن حسب الكمية، الإدخال للمخزون بالدينار،
     * وقيد: مدين مخزون الفرع / دائن بضاعة في الطريق.
     *
     * @param array{received_date:string, warehouse_id?:int, sale_prices?:array<int,mixed>} $data
     */
    public function receive(PurchaseInvoice $inv, array $data, User $user): PurchaseInvoice
    {
        if (! $inv->isImport() || ! $inv->inTransit()) {
            throw new AccountingException('هذه الفاتورة ليست في الطريق.');
        }
        $date = Carbon::parse($data['received_date'] ?? now())->toDateString();
        $this->journal->assertDateIsOpen($date);
        if ($date < $inv->invoice_date->toDateString()) {
            throw new AccountingException('تاريخ الاستلام قبل تاريخ الفاتورة.');
        }
        $wh = $this->warehouse($data['warehouse_id'] ?? $inv->warehouse_id, $user);
        $inv->load('lines.item', 'supplier');

        return DB::transaction(function () use ($inv, $data, $date, $wh, $user) {
            $lines = $inv->lines->map(fn ($l) => [
                'model' => $l, 'item' => $l->item, 'qty' => $l->qty, 'base' => Money::toMinor($l->line_base),
                'sale_price' => $data['sale_prices'][$l->id] ?? null, 'imei' => $l->imei,
            ])->all();
            $costsBase = Money::toMinor($inv->costs_base);
            $inv->update(['warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id]);
            $this->stockIn($inv, $lines, $costsBase, $wh, $date, 'purchase_import');
            $total = Money::toMinor($inv->subtotal_base) + $costsBase;

            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "استلام بضاعة مستوردة {$inv->number} — {$inv->supplier->name}",
                'reference' => $inv->number, 'branch_id' => $wh->branch_id,
                'source_type' => 'purchase_receive', 'source_id' => $inv->id,
                'lines' => [
                    ['account' => "inventory.branch.{$wh->branch_id}", 'debit' => Money::fromMinor($total)],
                    ['account' => 'goods_in_transit', 'credit' => Money::fromMinor($total)],
                ],
            ]);
            $inv->update(['status' => 'received', 'received_date' => $date, 'total_cost' => Money::fromMinor($total), 'receive_entry_id' => $entry->id, 'received_by' => $user->id]);
            AuditLog::record('purchase.receive', "استلام فاتورة الاستيراد {$inv->number}", $inv, ['total' => $inv->total_cost]);

            return $inv->load('lines.item', 'costs');
        });
    }

    /**
     * إلغاء فاتورة استيراد ما زالت في الطريق: يُعكس قيد الفاتورة وكل قيود تكاليف الشحن المرتبطة بها،
     * فيرجع رصيد المورد والصناديق/الخزنة كما كانت، وتصبح الفاتورة «ملغاة».
     *
     * @param array{cancel_date:string, reason:string} $data
     */
    public function cancelImport(PurchaseInvoice $inv, array $data, User $user): PurchaseInvoice
    {
        if (! $inv->isImport() || ! $inv->inTransit()) {
            throw new AccountingException('يمكن إلغاء فاتورة استيراد ما زالت في الطريق فقط. بعد الاستلام استخدم مردود المشتريات.');
        }
        $date = Carbon::parse($data['cancel_date'] ?? now())->toDateString();
        $this->journal->assertDateIsOpen($date);
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new AccountingException('اكتب سبب الإلغاء.');
        }
        $inv->load('costs.journalEntry.lines', 'journalEntry.lines');
        $last = $inv->costs->max(fn ($c) => $c->cost_date->toDateString()) ?? $inv->invoice_date->toDateString();
        if ($date < max($last, $inv->invoice_date->toDateString())) {
            throw new AccountingException('تاريخ الإلغاء قبل تاريخ الفاتورة أو آخر تكلفة شحن.');
        }

        return DB::transaction(function () use ($inv, $date, $reason, $user) {
            $why = "إلغاء فاتورة الاستيراد {$inv->number}: {$reason}";
            foreach ($inv->costs as $c) {
                if ($c->journalEntry && ! $c->journalEntry->isReversed()) {
                    $this->journal->reverse($c->journalEntry, $date, $why);
                }
            }
            if ($inv->journalEntry && ! $inv->journalEntry->isReversed()) {
                $this->journal->reverse($inv->journalEntry, $date, $why);
            }
            $inv->update(['status' => 'cancelled', 'cancelled_date' => $date, 'cancel_reason' => $reason, 'cancelled_by' => $user->id]);
            AuditLog::record('purchase.cancel', "إلغاء فاتورة الاستيراد {$inv->number}", $inv, ['reason' => $reason]);

            return $inv;
        });
    }

    /**
     * توزيع التكاليف على الأسطر حسب الكمية: نصيب القطعة = التكاليف ÷ عدد القطع.
     * فرق التقريب يُضاف إلى آخر سطر حتى يتطابق المجموع.
     *
     * @param  list<int>  $qtys
     * @return list<int>
     */
    public static function allocateByQty(array $qtys, int $costs): array
    {
        $totalQty = array_sum($qtys);
        if ($costs === 0 || $totalQty === 0) {
            return array_fill(0, count($qtys), 0);
        }
        $shares = [];
        foreach ($qtys as $q) {
            $shares[] = (int) round($costs * $q / $totalQty);
        }
        $shares[count($shares) - 1] += $costs - array_sum($shares);

        return $shares;
    }

    /** إدخال الأسطر للمخزون بتكلفتها النهائية (السعر بالدينار + نصيب الشحن) */
    private function stockIn(PurchaseInvoice $inv, array $lines, int $costsBase, Warehouse $wh, string $date, string $type): void
    {
        $shares = self::allocateByQty(array_column($lines, 'qty'), $costsBase);
        foreach (array_values($lines) as $i => $l) {
            $total = $l['base'] + $shares[$i];
            $unitCost = (int) round($total / $l['qty']);
            $attrs = [
                'cost_share' => Money::fromMinor($shares[$i]), 'unit_cost' => Money::fromMinor($unitCost), 'total_cost' => Money::fromMinor($total),
                'sale_price' => $this->priceOrNull($l['sale_price'] ?? null),
            ];
            if (isset($l['model'])) {
                $l['model']->update($attrs);
            } else {
                $inv->lines()->create($attrs + [
                    'item_id' => $l['item']->id, 'qty' => $l['qty'], 'unit_price' => Money::fromMinor($l['unit']),
                    'line_total' => Money::fromMinor($l['total']), 'line_base' => Money::fromMinor($l['base']), 'imei' => $l['imei'],
                ]);
            }
            $rate = $inv->kind === 'import' ? (float) $inv->fx_rate : (float) (\App\Models\ExchangeRate::rateFor('USD', $date) ?: 0);
            $costRate = \App\Services\Inventory\PriceUpdateService::blendCostRate($l['item'], $total, $rate);
            $this->inventory->receive($l['item'], $wh, $l['qty'], $date, $type, 'purchase_invoice', $inv->id, $total, null, [
                'document_number' => $inv->number, 'party_type' => $inv->supplier_id ? 'supplier' : null, 'party_id' => $inv->supplier_id,
                'party_name' => $inv->partyName(), 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
            ]);
            $update = ['last_cost' => Money::fromMinor($unitCost)] + ($costRate !== null ? ['cost_rate' => $costRate] : []);
            if ($attrs['sale_price'] !== null) {
                $update['sale_price'] = $attrs['sale_price'];
                // سعر الدولار الذي بُني عليه سعر البيع (لتحديث الأسعار عند تغير سعر الصرف)
                $update['price_rate'] = $inv->kind === 'import' ? $inv->fx_rate : (\App\Models\ExchangeRate::rateFor('USD', $date) ?: null);
            }
            $l['item']->update($update);
        }
    }

    /**
     * سطر تكلفة شحن: يحسب قيمته بالدينار وطرفه الدائن في القيد.
     * المصدر: صندوق/مصرف (دينار)، خزنة دولار (بمتوسط تكلفة الدولار فيها)، أو آجل على مورد/شركة شحن (بعملته).
     */
    private function costLine(array $c, string $date, User $user): array
    {
        $desc = trim((string) ($c['description'] ?? '')) ?: 'تكلفة شحن';
        $currency = ($c['currency_code'] ?? 'LYD') === 'USD' ? 'USD' : 'LYD';
        $amount = Money::toMinor($c['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException("أدخل مبلغ «{$desc}».");
        }
        $row = ['description' => $desc, 'currency_code' => $currency, 'amount' => Money::fromMinor($amount), 'pay_account_id' => null, 'supplier_id' => null];

        if (! empty($c['supplier_id'])) {
            $supplier = $this->supplier($c['supplier_id'], $currency, true);
            $rate = $currency === 'USD' ? $this->rate($c['fx_rate'] ?? null, $date) : '1';
            $base = $currency === 'USD' ? Money::toMinor(Money::multiply(Money::fromMinor($amount), $rate)) : $amount;
            $journal = ['account' => $supplier->account, 'credit' => Money::fromMinor($base)]
                + ($currency === 'USD' ? ['fx_credit' => Money::fromMinor($amount), 'fx_rate' => $rate] : []);
            $row['supplier_id'] = $supplier->id;
        } else {
            $account = $this->treasury->assertMoneyAccount($c['pay_account_id'] ?? null, $user, $currency);
            if ($currency === 'USD') {
                $base = $this->treasury->safeOutBase($account, $amount);
                $rate = TreasuryService::rateOf($base, $amount);
                $journal = ['account' => $account, 'credit' => Money::fromMinor($base), 'fx_credit' => Money::fromMinor($amount), 'fx_rate' => $rate];
            } else {
                $base = $amount;
                $rate = '1';
                $journal = ['account' => $account, 'credit' => Money::fromMinor($base)];
            }
            $row['pay_account_id'] = $account->id;
        }

        return ['description' => $desc, 'base' => $base, 'journal' => $journal, 'row' => $row + ['fx_rate' => $rate, 'amount_base' => Money::fromMinor($base)]];
    }

    private function filledCosts(array $costs): array
    {
        return array_values(array_filter($costs, fn ($c) => Money::toMinor($c['amount'] ?? 0) !== 0 || trim((string) ($c['description'] ?? '')) !== ''));
    }

    /** @return list<array{item:Item, qty:int, unit:int, total:int, base:int, sale_price:mixed, imei:?string}> */
    private function lines(array $raw, string $currency, string $rate): array
    {
        $out = [];
        foreach ($raw as $l) {
            if (empty($l['item_id'])) {
                continue;
            }
            $item = Item::find($l['item_id']) ?? throw new AccountingException('صنف غير موجود.');
            $q = $l['qty'] ?? null;
            if (! is_numeric($q) || (int) $q != $q || (int) $q <= 0) {
                throw new AccountingException("الكمية للصنف «{$item->name}» يجب أن تكون عدداً صحيحاً أكبر من صفر.");
            }
            $unit = Money::toMinor($l['unit_price'] ?? 0);
            if ($unit < 0) {
                throw new AccountingException("سعر الصنف «{$item->name}» لا يمكن أن يكون سالباً.");
            }
            $total = Money::toMinor(Money::multiply(Money::fromMinor($unit), (int) $q));
            $base = $currency === 'USD' ? Money::toMinor(Money::multiply(Money::fromMinor($total), $rate)) : $total;
            $out[] = ['item' => $item, 'qty' => (int) $q, 'unit' => $unit, 'total' => $total, 'base' => $base,
                'sale_price' => $l['sale_price'] ?? null, 'imei' => ($l['imei'] ?? null) ?: null];
        }
        if (! $out) {
            throw new AccountingException('أضف صنفاً واحداً على الأقل.');
        }
        if (array_sum(array_column($out, 'base')) <= 0) {
            throw new AccountingException('قيمة الفاتورة صفر، أدخل أسعار الأصناف.');
        }

        return $out;
    }

    private function supplier($id, string $currency, bool $required): ?Supplier
    {
        if (! $id) {
            if ($required) {
                throw new AccountingException('اختر المورد (إلزامي في الشراء الآجل والاستيراد).');
            }

            return null;
        }
        $s = Supplier::with('account')->find($id) ?? throw new AccountingException('المورد غير موجود.');
        if (! $s->is_active) {
            throw new AccountingException("المورد {$s->name} موقوف.");
        }
        if ($s->currency_code !== $currency) {
            throw new AccountingException($currency === 'USD'
                ? "المورد {$s->name} حسابه بالدينار، اختر مورداً بالدولار."
                : "المورد {$s->name} حسابه بالدولار، اختر مورداً بالدينار.");
        }

        return $s;
    }

    private function warehouse($id, User $user): Warehouse
    {
        $wh = Warehouse::allowedFor($user)->find($id) ?? throw new AccountingException('اختر مستودعاً ضمن صلاحياتك.');
        if (! $wh->is_active) {
            throw new AccountingException("المستودع {$wh->name} موقوف.");
        }

        return $wh;
    }

    private function rate($rate, string $date): string
    {
        $rate = ($rate !== null && $rate !== '') ? $rate : ExchangeRate::rateFor('USD', $date);
        if (! $rate || ! is_numeric($rate) || (float) $rate <= 0) {
            throw new AccountingException("لا يوجد سعر صرف للدولار بتاريخ {$date}، أدخله.");
        }

        return number_format((float) $rate, 4, '.', '');
    }

    private function priceOrNull($v): ?string
    {
        return ($v === null || $v === '' || Money::toMinor($v) <= 0) ? null : Money::normalize($v);
    }

    private function number(string $kind, FiscalYear $year): string
    {
        return sprintf('%s-%s-%05d', PurchaseInvoice::KINDS[$kind][1], $year->start_date->format('Y'), NumberSequence::next("purchase.{$kind}.{$year->id}"));
    }
}
