<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockBalance;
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
 * مرتجع المبيعات: حر (أدخل الأصناف مباشرة) أو من فاتورة (تنزل أصنافها بالكمية المتبقية).
 * يُرد للزبون نقداً من صندوق/مصرف، أو يُخصم من حساب العميل (يُقيَّد لصالحه).
 * القيد: مدين مردودات المبيعات / دائن الصندوق أو العميل — ومدين المخزون / دائن تكلفة البضاعة المباعة.
 * التكلفة: من الفاتورة الأصلية إن وُجدت، وإلا بمتوسط تكلفة الصنف الحالية في المستودع.
 */
class SalesReturnService
{
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury) {}

    /**
     * @param array{return_date?:string, sales_invoice_id?:int|null, customer_id?:int|null, customer_name?:string|null, warehouse_id?:int,
     *   refund_type:string, refund_account_id?:int|null, fx_rate?:mixed, notes?:string|null,
     *   lines:list<array{item_id?:int, invoice_line_id?:int|null, qty:mixed, unit_price?:mixed, imei?:string|null}>} $data
     */
    public function post(array $data, User $user): SalesReturn
    {
        $date = Carbon::parse($data['return_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $inv = null;
        if (! empty($data['sales_invoice_id'])) {
            $inv = SalesInvoice::with('lines.item', 'customer.account')->find($data['sales_invoice_id']) ?? throw new AccountingException('الفاتورة غير موجودة.');
            $ids = $user->allowedBranchIds();
            if ($ids && ! in_array($inv->branch_id, $ids, true)) {
                throw new AccountingException('الفاتورة من فرع خارج صلاحياتك.');
            }
            if ($date < $inv->invoice_date->toDateString()) {
                throw new AccountingException('تاريخ المرتجع قبل تاريخ الفاتورة.');
            }
        }
        $wh = Warehouse::allowedFor($user)->find($data['warehouse_id'] ?? $inv?->warehouse_id) ?? throw new AccountingException('اختر مستودعاً ضمن صلاحياتك.');

        $customer = $inv ? $inv->customer : (! empty($data['customer_id']) ? (Customer::with('account')->find($data['customer_id']) ?? throw new AccountingException('العميل غير موجود.')) : null);
        $currency = $inv ? $inv->currency_code : ($customer?->currency_code ?? 'LYD');
        $usd = $currency === 'USD';
        $rate = $inv ? number_format((float) $inv->fx_rate, 4, '.', '') : ($usd ? $this->rate($data['fx_rate'] ?? null, $date) : '1');

        // مرتجع على وردية محددة (المحاسب أثناء مراجعة الوردية): يُرد من خزينة الكاشير ويُنسب للوردية
        $shift = null;
        if (! empty($data['shift_id'])) {
            $shift = \App\Models\Shift::find($data['shift_id']);
            if (! $shift || ! $shift->isPending() || ! $user->can('shifts.manage')) {
                throw new AccountingException('الوردية غير موجودة أو مقفلة، أو ليست لديك صلاحية تعديل الورديات.');
            }
        }
        $refund = $data['refund_type'] ?? ($customer ? 'credit' : 'cash');
        $refundAccount = null;
        if ($refund === 'credit') {
            if (! $customer) {
                throw new AccountingException('الخصم من الحساب يتطلب اختيار العميل، أو اختر الرد النقدي.');
            }
        }
        $usdShift = null;
        if ($refund === 'credit') {
            // يُقيَّد على حساب العميل
        } elseif ($refund === 'cash' && $usd) {
            // رد نقدي بالدولار: من خزينة دولار الكاشير ضمن ورديته (أو خزنة يختارها المحاسب)
            if ($shift) {
                $usdShift = $shift;
            } elseif (! empty($data['refund_account_id']) && $user->can('shifts.manage')) {
                $refundAccount = $this->treasury->assertMoneyAccount($data['refund_account_id'], $user, 'USD');
            } else {
                $usdShift = app(\App\Services\Staff\ShiftService::class)->ensureOpen($user, (int) ($inv?->branch_id ?? $user->branch_id));
            }
        } elseif ($refund === 'cash' && $shift) {
            $refundAccount = $shift->cashAccount;
        } elseif ($refund === 'cash' && $user->can('shifts.manage')) {
            // المحاسب يختار من أي خزينة يُرد المبلغ؛ خزينة كاشير لها وردية لم تُقفل يُنسب المرتجع لورديته لتبقى مطابقة
            $refundAccount = $this->treasury->assertMoneyAccount($data['refund_account_id'] ?? null, $user, 'LYD');
            $shift = self::pendingShiftFor($refundAccount);
        } elseif ($refund === 'cash') {
            // موظف المبيعات (عند السماح له بالمرتجع): يُرد من خزينته ضمن ورديته فقط
            $shift = app(\App\Services\Staff\ShiftService::class)->ensureOpen($user, (int) ($inv?->branch_id ?? $wh->branch_id));
            $refundAccount = $shift->cashAccount;
        } elseif ($refund === 'account' && ($data['_credit_account'] ?? null) instanceof \App\Models\Account) {
            // داخلي: إرجاع طلبية توصيل لم تُسلَّم — يُقيَّد لصالح شركة التوصيل
            $refundAccount = $data['_credit_account'];
        } else {
            throw new AccountingException('طريقة الرد غير صحيحة.');
        }

        $returned = $inv ? $inv->returnedQty() : [];
        $toBase = fn (int $v) => $usd ? Money::toMinor(Money::multiply(Money::fromMinor($v), $rate)) : $v;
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
                throw new AccountingException("كمية المرتجع للصنف «{$item->name}» يجب أن تكون عدداً صحيحاً.");
            }
            $q = (int) $q;
            if ($invLine) {
                $available = $invLine->qty - ($returned[$invLine->id] ?? 0);
                if ($q > $available) {
                    throw new AccountingException("الكمية المتاحة للإرجاع من «{$item->name}» في الفاتورة {$inv->number} هي {$available} فقط.");
                }
                $returned[$invLine->id] = ($returned[$invLine->id] ?? 0) + $q;
            }
            $unit = isset($raw['unit_price']) && $raw['unit_price'] !== '' ? Money::toMinor($raw['unit_price'])
                : ($invLine ? Money::toMinor($invLine->netUnit()) : Money::toMinor($item->sale_price ?? 0));
            if ($unit < 0) {
                throw new AccountingException("سعر «{$item->name}» لا يمكن أن يكون سالباً.");
            }
            // التكلفة: من الفاتورة، أو متوسط التكلفة الحالية في المستودع، أو آخر تكلفة شراء
            if ($invLine) {
                $cost = $q === $invLine->qty ? Money::toMinor($invLine->cost_total) : (int) round(Money::toMinor($invLine->cost_total) * $q / $invLine->qty);
            } else {
                $b = StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->first();
                $unitCost = $b && $b->qty > 0 ? (int) round(Money::toMinor($b->avg_value) / $b->qty) : Money::toMinor($item->last_cost ?? 0);
                $cost = $unitCost * $q;
            }
            $total = $unit * $q;
            $lines[] = ['item' => $item, 'invLine' => $invLine, 'qty' => $q, 'unit' => $unit, 'total' => $total, 'base' => $toBase($total), 'cost' => $cost,
                'imei' => ($raw['imei'] ?? null) ?: null, 'defective' => filter_var($raw['defective'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        }
        if (! $lines) {
            throw new AccountingException('أدخل كمية المرتجع لصنف واحد على الأقل.');
        }
        $total = array_sum(array_column($lines, 'total'));
        if ($total <= 0) {
            throw new AccountingException('قيمة المرتجع صفر.');
        }

        return DB::transaction(function () use ($data, $date, $year, $inv, $wh, $customer, $currency, $usd, $rate, $refund, $refundAccount, $lines, $total, $user, $shift, $usdShift) {
            if ($usdShift) {
                $refundAccount = app(\App\Services\Staff\ShiftService::class)->attachUsd($usdShift);
            }
            $base = array_sum(array_column($lines, 'base'));
            $cost = array_sum(array_column($lines, 'cost'));
            $ret = SalesReturn::create([
                'number' => sprintf('SR-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("sales_return.{$year->id}")),
                'return_date' => $date, 'sales_invoice_id' => $inv?->id, 'customer_id' => $customer?->id,
                'customer_name' => $customer ? null : (trim((string) ($data['customer_name'] ?? $inv?->customer_name ?? '')) ?: null),
                'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id, 'refund_type' => $refund, 'refund_account_id' => $refundAccount?->id,
                'currency_code' => $currency, 'fx_rate' => $rate, 'total' => Money::fromMinor($total), 'total_base' => Money::fromMinor($base),
                'cost_total' => Money::fromMinor($cost), 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
                'shift_id' => $shift?->id ?? \App\Models\Shift::openFor($user)?->id,
            ]);
            foreach ($lines as $l) {
                $ret->lines()->create([
                    'sales_invoice_line_id' => $l['invLine']?->id, 'item_id' => $l['item']->id, 'qty' => $l['qty'], 'unit_price' => Money::fromMinor($l['unit']),
                    'line_total' => Money::fromMinor($l['total']), 'line_base' => Money::fromMinor($l['base']), 'cost' => Money::fromMinor($l['cost']), 'imei' => $l['imei'],
                    'defective' => $l['defective'], 'defect_status' => $l['defective'] ? 'pending' : null,
                ]);
                if ($l['invLine']) {
                    app(WarrantyService::class)->release($l['invLine'], $l['qty'], $l['imei'], $ret);
                }
                $this->inventory->receive($l['item'], $wh, $l['qty'], $date, 'sales_return', 'sales_return', $ret->id, $l['cost'], null, [
                    'document_number' => $ret->number, 'party_type' => $customer ? 'customer' : null, 'party_id' => $customer?->id,
                    'party_name' => $ret->partyName(), 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
                ]);
            }
            $journal = [['account' => 'sales_returns', 'debit' => Money::fromMinor($base)]];
            $journal[] = $refund === 'credit'
                ? ['account' => $customer->account, 'credit' => Money::fromMinor($base)] + ($usd ? ['fx_credit' => Money::fromMinor($total), 'fx_rate' => $rate] : [])
                : ['account' => $refundAccount, 'credit' => Money::fromMinor($base)] + ($usd ? ['fx_credit' => Money::fromMinor($total), 'fx_rate' => $rate] : []);
            if ($cost > 0) {
                $journal[] = ['account' => "inventory.branch.{$wh->branch_id}", 'debit' => Money::fromMinor($cost)];
                $journal[] = ['account' => 'cogs', 'credit' => Money::fromMinor($cost)];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "مرتجع مبيعات {$ret->number}".($inv ? " على {$inv->number}" : '')." — {$ret->partyName()}".($refund === 'cash' ? ' (رد نقدي)' : ''),
                'reference' => $inv?->number ?? $ret->number, 'branch_id' => $wh->branch_id,
                'source_type' => 'sales_return', 'source_id' => $ret->id, 'lines' => $journal,
                'shift_id' => $usdShift?->id ?? ($shift?->opening_cash !== null ? $shift->id : null),
            ], ['exact' => true]);
            $ret->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('sale.return', "مرتجع مبيعات {$ret->number}", $ret, ['total' => $ret->total]);

            return $ret->load('lines.item');
        });
    }

    /** الوردية غير المقفلة على خزينة كاشير (المفتوحة أولاً، ثم آخر وردية مسلّمة) */
    public static function pendingShiftFor(\App\Models\Account $account): ?\App\Models\Shift
    {
        return \App\Models\Shift::where('cash_account_id', $account->id)->whereIn('status', ['open', 'submitted'])
            ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")->latest('id')->first();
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
