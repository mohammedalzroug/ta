<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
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
 * مردود المشتريات: حر (أدخل الأصناف مباشرة) أو من فاتورة (تنزل أصنافها بالكمية المتبقية).
 * - القيمة = السعر × الكمية بعملة المورد (الدولار بسعر صرف الفاتورة، أو سعر اليوم في المردود الحر).
 * - يُخصم من حساب المورد، أو يُسترد نقداً إلى صندوق/مصرف (بالدينار).
 * - يخرج من المخزون بتكلفته الفعلية؛ الفرق إلى حساب فروقات مردودات المشتريات.
 */
class PurchaseReturnService
{
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury) {}

    /**
     * @param array{return_date?:string, purchase_invoice_id?:int|null, supplier_id?:int|null, warehouse_id?:int,
     *   refund_type?:string, refund_account_id?:int|null, fx_rate?:mixed, notes?:string|null,
     *   lines:list<array{item_id?:int, invoice_line_id?:int|null, qty:mixed, unit_price?:mixed, imei?:string|null}>} $data
     */
    public function post(array $data, User $user): PurchaseReturn
    {
        $date = Carbon::parse($data['return_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $inv = null;
        if (! empty($data['purchase_invoice_id'])) {
            $inv = PurchaseInvoice::with('lines.item', 'supplier.account')->find($data['purchase_invoice_id']) ?? throw new AccountingException('الفاتورة غير موجودة.');
            if (! $inv->canReturn()) {
                throw new AccountingException($inv->inTransit()
                    ? 'البضاعة ما زالت في الطريق، استلمها أولاً أو ألغِ الفاتورة.'
                    : 'لا يمكن عمل مردود على هذه الفاتورة.');
            }
            $ids = $user->allowedBranchIds();
            if ($ids && ! in_array($inv->branch_id, $ids, true)) {
                throw new AccountingException('الفاتورة من فرع خارج صلاحياتك.');
            }
            if ($date < ($inv->received_date ?? $inv->invoice_date)->toDateString()) {
                throw new AccountingException('تاريخ المردود قبل تاريخ دخول البضاعة.');
            }
        }
        $wh = Warehouse::allowedFor($user)->find($data['warehouse_id'] ?? $inv?->warehouse_id) ?? throw new AccountingException('اختر مستودعاً ضمن صلاحياتك.');

        $supplier = $inv ? $inv->supplier : (! empty($data['supplier_id']) ? (Supplier::with('account')->find($data['supplier_id']) ?? throw new AccountingException('المورد غير موجود.')) : null);
        $currency = $inv ? $inv->currency_code : ($supplier?->currency_code ?? 'LYD');
        $usd = $currency === 'USD';
        $rate = $inv ? number_format((float) $inv->fx_rate, 4, '.', '') : ($usd ? $this->rate($data['fx_rate'] ?? null, $date) : '1');

        $refund = ($data['refund_type'] ?? null) ?: ($supplier ? 'supplier' : 'cash');
        $refundAccount = null;
        if ($refund === 'supplier') {
            if (! $supplier) {
                throw new AccountingException('الخصم من الحساب يتطلب اختيار المورد، أو اختر الاسترداد النقدي.');
            }
        } elseif ($refund === 'cash') {
            if ($usd) {
                throw new AccountingException('مردود المشتريات بالدولار يُخصم من حساب المورد.');
            }
            $refundAccount = $this->treasury->assertMoneyAccount($data['refund_account_id'] ?? null, $user, 'LYD');
        } else {
            throw new AccountingException('طريقة الاسترداد غير صحيحة.');
        }

        $returned = $inv ? $inv->returnedQty() : [];
        $lines = [];
        foreach ($data['lines'] ?? [] as $raw) {
            $q = $raw['qty'] ?? null;
            if ($q === null || $q === '' || (string) $q === '0') {
                continue;
            }
            $invLine = null;
            if ($inv) {
                $invLine = $inv->lines->firstWhere('id', (int) ($raw['invoice_line_id'] ?? 0)) ?? throw new AccountingException('سطر غير موجود في الفاتورة '.$inv->number.'.');
                $item = $invLine->item;
            } else {
                $item = Item::find($raw['item_id'] ?? 0) ?? throw new AccountingException('صنف غير موجود.');
            }
            if (! is_numeric($q) || (int) $q != $q || (int) $q <= 0) {
                throw new AccountingException("كمية المردود للصنف «{$item->name}» يجب أن تكون عدداً صحيحاً.");
            }
            $q = (int) $q;
            if ($invLine) {
                $available = $invLine->qty - ($returned[$invLine->id] ?? 0);
                if ($q > $available) {
                    throw new AccountingException("الكمية المتاحة للإرجاع من «{$item->name}» هي {$available} فقط.");
                }
                $returned[$invLine->id] = ($returned[$invLine->id] ?? 0) + $q;
            }
            $unit = isset($raw['unit_price']) && $raw['unit_price'] !== '' ? Money::toMinor($raw['unit_price'])
                : ($invLine ? Money::toMinor($invLine->unit_price) : ($usd ? 0 : Money::toMinor($item->last_cost ?? 0)));
            if ($unit < 0) {
                throw new AccountingException("سعر «{$item->name}» لا يمكن أن يكون سالباً.");
            }
            $total = $unit * $q;
            $base = $usd
                ? ($invLine && $q === $invLine->qty && $unit === Money::toMinor($invLine->unit_price) ? Money::toMinor($invLine->line_base) : Money::toMinor(Money::multiply(Money::fromMinor($total), $rate)))
                : $total;
            $lines[] = ['item' => $item, 'invLine' => $invLine, 'qty' => $q, 'unit' => $unit, 'total' => $total, 'base' => $base, 'imei' => ($raw['imei'] ?? null) ?: null];
        }
        if (! $lines) {
            throw new AccountingException('أدخل كمية المردود لصنف واحد على الأقل.');
        }

        return DB::transaction(function () use ($data, $date, $year, $inv, $wh, $supplier, $currency, $usd, $rate, $refund, $refundAccount, $lines, $user) {
            $total = array_sum(array_column($lines, 'total'));
            $base = array_sum(array_column($lines, 'base'));
            $partyName = $supplier?->name ?? 'مشتريات نقدية';
            $ret = PurchaseReturn::create([
                'number' => sprintf('PR-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("purchase.return.{$year->id}")),
                'return_date' => $date, 'purchase_invoice_id' => $inv?->id, 'supplier_id' => $supplier?->id,
                'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id, 'refund_type' => $refund, 'refund_account_id' => $refundAccount?->id,
                'currency_code' => $currency, 'fx_rate' => $rate,
                'total' => Money::fromMinor($total), 'total_base' => Money::fromMinor($base), 'cost_total' => 0,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);

            $cost = 0;
            foreach ($lines as $l) {
                $costs = $this->inventory->issue($l['item'], $wh, $l['qty'], $date, 'purchase_return', 'purchase_return', $ret->id, [
                    'document_number' => $ret->number, 'party_type' => $supplier ? 'supplier' : null, 'party_id' => $supplier?->id,
                    'party_name' => $partyName, 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
                ]);
                $lineCost = InventoryService::official($costs, $date);
                $cost += $lineCost;
                $ret->lines()->create([
                    'purchase_invoice_line_id' => $l['invLine']?->id, 'item_id' => $l['item']->id, 'qty' => $l['qty'],
                    'unit_price' => Money::fromMinor($l['unit']), 'line_total' => Money::fromMinor($l['total']),
                    'line_base' => Money::fromMinor($l['base']), 'cost' => Money::fromMinor($lineCost), 'imei' => $l['imei'],
                ]);
            }
            $diff = $cost - $base; // موجب = خسارة

            $journal = [];
            if ($refund === 'supplier') {
                $journal[] = ['account' => $supplier->account, 'debit' => Money::fromMinor($base)]
                    + ($usd ? ['fx_debit' => Money::fromMinor($total), 'fx_rate' => $rate] : []);
            } else {
                $journal[] = ['account' => $refundAccount, 'debit' => Money::fromMinor($base)];
            }
            if ($diff !== 0) {
                $journal[] = ['account' => 'purchase_return_diff', $diff > 0 ? 'debit' : 'credit' => Money::fromMinor(abs($diff)), 'memo' => 'فرق تكلفة المخزون عن قيمة المردود'];
            }
            if ($cost > 0) {
                $journal[] = ['account' => "inventory.branch.{$wh->branch_id}", 'credit' => Money::fromMinor($cost)];
            }

            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "مردود مشتريات {$ret->number}".($inv ? " على {$inv->number}" : '')." — {$partyName}".($refund === 'cash' ? ' (استرداد نقدي)' : ''),
                'reference' => $inv ? ($inv->supplier_ref ?: $inv->number) : $ret->number,
                'branch_id' => $wh->branch_id, 'source_type' => 'purchase_return', 'source_id' => $ret->id, 'lines' => $journal,
            ], ['exact' => true]);
            $ret->update(['cost_total' => Money::fromMinor($cost), 'diff' => Money::fromMinor($diff), 'journal_entry_id' => $entry->id]);
            AuditLog::record('purchase.return', "مردود مشتريات {$ret->number}", $ret, ['total' => $ret->total, 'cost' => $ret->cost_total]);

            return $ret->load('lines.item');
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
