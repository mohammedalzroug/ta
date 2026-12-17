<?php

namespace App\Services\Purchasing;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\InventoryService;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * مردود المشتريات: إرجاع جزء من أصناف فاتورة مشتريات للمورد بسعر الشراء.
 * - قيمة المردود = سعر الشراء × الكمية (بعملة الفاتورة، وبسعر صرف الفاتورة للاستيراد).
 * - يُخصم من حساب المورد، أو يُسترد نقداً لصندوق/مصرف (فواتير الدينار).
 * - يخرج من المخزون بتكلفته الفعلية؛ الفرق (نصيب الشحن غالباً) إلى حساب فروقات مردودات المشتريات.
 */
class PurchaseReturnService
{
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury) {}

    /**
     * @param array{return_date:string, refund_type?:string, refund_account_id?:int|null, notes?:string|null,
     *   lines:array<int, array{qty:mixed, imei?:string|null}>} $data  lines مفهرسة برقم سطر الفاتورة
     */
    public function post(PurchaseInvoice $inv, array $data, User $user): PurchaseReturn
    {
        if (! $inv->canReturn()) {
            throw new AccountingException($inv->inTransit()
                ? 'البضاعة ما زالت في الطريق، استلمها أولاً أو ألغِ الفاتورة.'
                : 'لا يمكن عمل مردود على هذه الفاتورة.');
        }
        $date = Carbon::parse($data['return_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $start = ($inv->received_date ?? $inv->invoice_date)->toDateString();
        if ($date < $start) {
            throw new AccountingException('تاريخ المردود قبل تاريخ دخول البضاعة.');
        }
        $wh = Warehouse::allowedFor($user)->find($inv->warehouse_id) ?? throw new AccountingException('مستودع الفاتورة خارج صلاحياتك.');
        $inv->load('lines.item', 'supplier.account');

        $refund = ($data['refund_type'] ?? null) ?: ($inv->supplier_id ? 'supplier' : 'cash');
        $refundAccount = null;
        if ($refund === 'supplier') {
            if (! $inv->supplier) {
                throw new AccountingException('الفاتورة بدون مورد، اختر الاسترداد النقدي.');
            }
        } elseif ($refund === 'cash') {
            if ($inv->currency_code !== 'LYD') {
                throw new AccountingException('مردود فاتورة الاستيراد يُخصم من حساب المورد.');
            }
            $refundAccount = $this->treasury->assertMoneyAccount($data['refund_account_id'] ?? null, $user, 'LYD');
        } else {
            throw new AccountingException('طريقة الاسترداد غير صحيحة.');
        }

        $returned = $inv->returnedQty();
        $rate = $inv->currency_code === 'USD' ? number_format((float) $inv->fx_rate, 4, '.', '') : '1';
        $lines = [];
        foreach ($inv->lines as $l) {
            $raw = $data['lines'][$l->id] ?? null;
            $q = is_array($raw) ? ($raw['qty'] ?? null) : $raw;
            if ($q === null || $q === '' || (string) $q === '0') {
                continue;
            }
            if (! is_numeric($q) || (int) $q != $q || (int) $q < 0) {
                throw new AccountingException("كمية المردود للصنف «{$l->item->name}» يجب أن تكون عدداً صحيحاً.");
            }
            $q = (int) $q;
            $available = $l->qty - ($returned[$l->id] ?? 0);
            if ($q > $available) {
                throw new AccountingException("الكمية المتاحة للإرجاع من «{$l->item->name}» هي {$available} فقط.");
            }
            $unit = Money::toMinor($l->unit_price);
            // آخر كمية متبقية تأخذ باقي قيمة السطر حتى لا يبقى فرق تقريب
            $total = $q === $available && ! isset($returned[$l->id]) ? Money::toMinor($l->line_total) : Money::toMinor(Money::multiply(Money::fromMinor($unit), $q));
            $base = $inv->currency_code === 'USD'
                ? ($q === $l->qty ? Money::toMinor($l->line_base) : Money::toMinor(Money::multiply(Money::fromMinor($total), $rate)))
                : $total;
            $lines[] = ['line' => $l, 'qty' => $q, 'unit' => $unit, 'total' => $total, 'base' => $base,
                'imei' => (is_array($raw) ? ($raw['imei'] ?? null) : null) ?: null];
        }
        if (! $lines) {
            throw new AccountingException('أدخل كمية المردود لصنف واحد على الأقل.');
        }

        return DB::transaction(function () use ($inv, $data, $date, $year, $wh, $refund, $refundAccount, $rate, $lines, $user) {
            $total = array_sum(array_column($lines, 'total'));
            $base = array_sum(array_column($lines, 'base'));
            $ret = PurchaseReturn::create([
                'number' => sprintf('PR-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("purchase.return.{$year->id}")),
                'return_date' => $date, 'purchase_invoice_id' => $inv->id, 'supplier_id' => $inv->supplier_id,
                'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id, 'refund_type' => $refund, 'refund_account_id' => $refundAccount?->id,
                'currency_code' => $inv->currency_code, 'fx_rate' => $rate,
                'total' => Money::fromMinor($total), 'total_base' => Money::fromMinor($base), 'cost_total' => 0,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);

            $cost = 0;
            foreach ($lines as $l) {
                $costs = $this->inventory->issue($l['line']->item, $wh, $l['qty'], $date, 'purchase_return', 'purchase_return', $ret->id, [
                    'document_number' => $ret->number, 'party_type' => $inv->supplier_id ? 'supplier' : null, 'party_id' => $inv->supplier_id,
                    'party_name' => $inv->partyName(), 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
                ]);
                $lineCost = InventoryService::official($costs, $date);
                $cost += $lineCost;
                $ret->lines()->create([
                    'purchase_invoice_line_id' => $l['line']->id, 'item_id' => $l['line']->item_id, 'qty' => $l['qty'],
                    'unit_price' => Money::fromMinor($l['unit']), 'line_total' => Money::fromMinor($l['total']),
                    'line_base' => Money::fromMinor($l['base']), 'cost' => Money::fromMinor($lineCost), 'imei' => $l['imei'],
                ]);
            }
            $diff = $cost - $base; // موجب = خسارة (تكلفة المخزون أكبر من المسترد)

            $journal = [];
            if ($refund === 'supplier') {
                $journal[] = ['account' => $inv->supplier->account, 'debit' => Money::fromMinor($base)]
                    + ($inv->currency_code === 'USD' ? ['fx_debit' => Money::fromMinor($total), 'fx_rate' => $rate] : []);
            } else {
                $journal[] = ['account' => $refundAccount, 'debit' => Money::fromMinor($base)];
            }
            if ($diff !== 0) {
                $journal[] = ['account' => 'purchase_return_diff', $diff > 0 ? 'debit' : 'credit' => Money::fromMinor(abs($diff)), 'memo' => 'فرق تكلفة المخزون عن قيمة المردود'];
            }
            $journal[] = ['account' => "inventory.branch.{$wh->branch_id}", 'credit' => Money::fromMinor($cost)];

            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "مردود مشتريات {$ret->number} على {$inv->number} — {$inv->partyName()}".($refund === 'cash' ? ' (استرداد نقدي)' : ''),
                'reference' => $inv->supplier_ref ?: $inv->number,
                'branch_id' => $wh->branch_id, 'source_type' => 'purchase_return', 'source_id' => $ret->id, 'lines' => $journal,
            ], ['exact' => true]);
            $ret->update(['cost_total' => Money::fromMinor($cost), 'diff' => Money::fromMinor($diff), 'journal_entry_id' => $entry->id]);
            AuditLog::record('purchase.return', "مردود مشتريات {$ret->number} على {$inv->number}", $ret, ['total' => $ret->total, 'cost' => $ret->cost_total]);

            return $ret->load('lines.item');
        });
    }
}
