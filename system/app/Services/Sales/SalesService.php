<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceService;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\InventoryService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Services\Staff\ShiftService;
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
    public function __construct(private JournalService $journal, private InventoryService $inventory, private TreasuryService $treasury, private CustomerService $customers, private ShiftService $shifts, private \App\Services\Finance\CashBoxService $boxes) {}

    /**
     * @param array{invoice_date?:string, warehouse_id:int, customer_id?:int|null, customer_name?:string|null, customer_phone?:string|null,
     *   currency_code?:string, fx_rate?:mixed, discount?:mixed, due_date?:string|null, notes?:string|null,
     *   lines:list<array{item_id:int, qty:mixed, unit_price?:mixed, imei?:string|null}>,
     *   services?:list<array{type:string, description?:string, amount:mixed, employee_id?:int|null}>,
     *   payments:list<array{method:string, amount:mixed, account_id?:int|null, reference?:string|null}>} $data
     */
    public function post(string $kind, array $data, User $user): SalesInvoice
    {
        if (! isset(SalesInvoice::KINDS[$kind])) {
            throw new AccountingException('نوع فاتورة غير معروف.');
        }
        // معرّف الفاتورة من الجهاز: إعادة الإرسال (ضغطتان أو مزامنة بعد انقطاع) لا تُنشئ فاتورة ثانية
        $uuid = trim((string) ($data['client_uuid'] ?? '')) ?: null;
        if ($uuid && ($existing = SalesInvoice::where('client_uuid', $uuid)->first())) {
            return $existing;
        }
        $date = Carbon::parse($data['invoice_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $wh = Warehouse::allowedFor($user)->find($data['warehouse_id'] ?? null) ?? throw new AccountingException('اختر مستودعاً ضمن صلاحياتك.');
        if (! $wh->is_active) {
            throw new AccountingException("المستودع {$wh->name} موقوف.");
        }
        // فاتورة منسية يضيفها المحاسب على وردية كاشير لم تُقفل: تُنسب للكاشير وورديته، ونقدها يدخل خزينته
        $onShift = null;
        if (! empty($data['shift_id'])) {
            $onShift = \App\Models\Shift::with('user', 'cashAccount')->find($data['shift_id']);
            if (! $onShift || ! $onShift->isPending() || ! $user->can('shifts.manage')) {
                throw new AccountingException('الوردية غير موجودة أو مقفلة، أو ليست لديك صلاحية تعديل الورديات.');
            }
            if ((int) $onShift->branch_id !== (int) $wh->branch_id) {
                throw new AccountingException('اختر مستودع فرع الوردية ('.($onShift->branch?->name ?? '').').');
            }
        }
        $seller = $onShift?->user ?? $user;
        $cashFor = fn ($id) => $onShift ? $onShift->cashAccount : $this->cashAccount($id, $user);
        $usdFor = fn ($id) => $onShift ? $this->boxes->usdBoxFor($onShift->user) : $this->usdCashAccount($id, $user);
        $currency = ($data['currency_code'] ?? 'LYD') === 'USD' ? 'USD' : 'LYD';
        $usd = $currency === 'USD';
        if ($usd && ! $user->can('sales.usd')) {
            throw new AccountingException('ليست لديك صلاحية البيع بالدولار.');
        }
        $rate = $usd ? $this->rate($data['fx_rate'] ?? null, $date) : '1';
        $canPrice = $user->can('sales.price_edit');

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
            // بالدولار: السعر الافتراضي = سعر الدينار ÷ سعر الصرف (مقرّب لسنتين)
            $defaultPrice = $usd ? Money::toMinor(number_format(((float) ($default ?? 0)) / (float) $rate, 2, '.', '')) : Money::toMinor($default ?? 0);
            $price = $canPrice && isset($l['unit_price']) && $l['unit_price'] !== '' ? Money::toMinor($l['unit_price']) : $defaultPrice;
            if ($price < 0) {
                throw new AccountingException("سعر «{$item->name}» لا يمكن أن يكون سالباً.");
            }
            $lines[] = ['item' => $item, 'qty' => (int) $q, 'unit' => $price, 'total' => $price * (int) $q, 'imei' => ($l['imei'] ?? null) ?: null];
        }
        // الخدمات: تركيب، صيانة بدون قطع، برمجة — بالدينار فقط
        $services = [];
        foreach ($data['services'] ?? [] as $sv) {
            $amount = Money::toMinor(($sv['amount'] ?? 0) ?: 0);
            $desc = trim((string) ($sv['description'] ?? ''));
            if ($amount === 0 && $desc === '') {
                continue;
            }
            $type = $sv['type'] ?? '';
            if (! isset(SalesInvoiceService::TYPES[$type])) {
                throw new AccountingException('نوع خدمة غير معروف.');
            }
            if ($usd) {
                throw new AccountingException('الخدمات تُباع بالدينار فقط.');
            }
            if ($amount <= 0) {
                throw new AccountingException('أدخل قيمة الخدمة «'.($desc ?: SalesInvoiceService::TYPES[$type][0]).'».');
            }
            $tech = null;
            if (! empty($sv['employee_id'])) {
                $tech = Employee::technicians()->find($sv['employee_id']) ?? throw new AccountingException('الفني غير موجود أو موقوف.');
            }
            if (SalesInvoiceService::TYPES[$type][2] && ! $tech && Employee::technicians()->exists()) {
                throw new AccountingException('اختر الفني الذي نفّذ خدمة «'.($desc ?: SalesInvoiceService::TYPES[$type][0]).'».');
            }
            $services[] = ['type' => $type, 'description' => $desc ?: SalesInvoiceService::TYPES[$type][0], 'total' => $amount, 'tech' => $tech,
                'rate' => $tech && SalesInvoiceService::TYPES[$type][2] ? (string) $tech->technician_rate : '0',
                'pay_share' => filter_var($sv['pay_share'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        }
        if (! $lines && ! $services) {
            throw new AccountingException('أضف صنفاً أو خدمة واحدة على الأقل.');
        }
        $itemsSubtotal = array_sum(array_column($lines, 'total'));
        $subtotal = $itemsSubtotal + array_sum(array_column($services, 'total'));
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

        // توزيع الخصم على الأسطر والخدمات حسب قيمتها (للمرتجعات وتقرير الربح ونسبة الفني)
        $left = $discount;
        $baseLeft = $totalBase;
        $alloc = function (array &$row, bool $last) use (&$left, &$baseLeft, $discount, $subtotal, $toBase) {
            $share = $last ? $left : (int) round($discount * $row['total'] / $subtotal);
            $left -= $share;
            $row['net'] = $row['total'] - $share;
            $row['base'] = $last ? $baseLeft : $toBase($row['net']);
            $baseLeft -= $row['base'];
        };
        foreach ($lines as $i => &$l) {
            $alloc($l, ! $services && $i === array_key_last($lines));
        }
        unset($l);
        foreach ($services as $i => &$sv) {
            $alloc($sv, $i === array_key_last($services));
        }
        unset($sv);
        foreach ($services as &$sv) {
            $sv['share'] = (int) round($sv['net'] * (float) $sv['rate'] / 100);
        }
        unset($sv);

        // الدفعات
        $delivery = null;
        $payments = [];
        $credit = 0;
        // دفعة واحدة بمبلغ «AUTO» = كامل الفاتورة (تسليم جهاز الصيانة)
        if (count($data['payments'] ?? []) === 1 && ($data['payments'][0]['amount'] ?? null) === 'AUTO') {
            $data['payments'][0]['amount'] = Money::fromMinor($total);
        }
        $usdRate = null;
        foreach ($data['payments'] ?? [] as $p) {
            $amount = Money::toMinor($p['amount'] ?? 0);
            if ($amount === 0) {
                continue;
            }
            if ($amount < 0) {
                throw new AccountingException('مبلغ دفع سالب.');
            }
            $method = $p['method'] ?? '';
            // دفع مختلط: دولار نقداً في فاتورة بالدينار — المبلغ المكتوب بالدولار ويُحسب بسعر صرف اليوم
            if ($method === 'usd') {
                if ($usd) {
                    throw new AccountingException('الفاتورة بالدولار: اختر «نقداً».');
                }
                if (! $user->can('sales.usd')) {
                    throw new AccountingException('ليست لديك صلاحية قبض الدولار.');
                }
                $usdRate ??= $this->rate($canPrice ? ($data['usd_rate'] ?? null) : null, $date);
                $base = Money::toMinor(Money::multiply(Money::fromMinor($amount), $usdRate));
                $payments[] = ['method' => 'usd', 'account' => $usdFor($p['account_id'] ?? null), 'amount' => $base, 'base' => $base,
                    'fx' => $amount, 'fx_rate' => $usdRate, 'reference' => null];

                continue;
            }
            $account = match ($method) {
                'cash' => $usd ? $usdFor($p['account_id'] ?? null) : $cashFor($p['account_id'] ?? null),
                'card', 'transfer' => $usd ? throw new AccountingException('البطاقة والتحويل للبيع بالدينار فقط.')
                    : Account::bySystemKey($method === 'card' ? 'card_clearing' : 'transfer_clearing'),
                'credit' => null,
                'delivery' => $usd ? throw new AccountingException('التوصيل للبيع بالدينار فقط.') : ($delivery ??= $this->deliveryCompany($data, $user))->account,
                default => throw new AccountingException('طريقة دفع غير معروفة.'),
            };
            if ($method === 'credit') {
                $credit += $amount;
            }
            $ref = in_array($method, ['card', 'transfer'], true) ? mb_substr(trim((string) ($p['reference'] ?? '')), 0, 60) : '';
            // البطاقة على ماكينة فرع آخر (عند تعطل ماكينة الفرع): القيمة تدخل حساب فرع الماكينة والفاتورة تبقى في فرعها
            $machine = null;
            if ($method === 'card' && ! empty($p['machine_branch_id']) && (int) $p['machine_branch_id'] !== (int) $wh->branch_id) {
                $machine = \App\Models\Branch::where('is_active', true)->find((int) $p['machine_branch_id'])
                    ?? throw new AccountingException('فرع ماكينة البطاقة غير موجود أو موقوف.');
            }
            $payments[] = ['method' => $method, 'account' => $account, 'amount' => $amount, 'reference' => $ref !== '' ? $ref : null, 'machine' => $machine];
        }
        // الزبون دفع بالدولار أكثر من الفاتورة: الباقي يُرد له بالدينار من خزينة الكاشير
        $paid = array_sum(array_column($payments, 'amount'));
        $usdPaid = array_sum(array_map(fn ($p) => $p['method'] === 'usd' ? $p['amount'] : 0, $payments));
        if ($paid > $total && $usdPaid > 0) {
            $change = $paid - $total;
            if ($change >= $usdPaid) {
                throw new AccountingException('الدفعات تزيد عن الفاتورة. الباقي يُرد فقط من زيادة الدولار.');
            }
            if ($credit > 0) {
                throw new AccountingException('لا يمكن رد باقٍ مع البيع الآجل؛ قلّل المبلغ الآجل.');
            }
            $payments[] = ['method' => 'change', 'account' => $cashFor(null), 'amount' => -$change, 'base' => -$change, 'reference' => null];
        }
        if ($delivery && (count($payments) !== 1)) {
            throw new AccountingException('فاتورة التوصيل تُحصَّل كاملة عند التسليم: اجعل «توصيل» طريقة الدفع الوحيدة.');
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
            if (! $usd) {
                $p['base'] ??= $p['amount'];

                continue;
            }
            $p['base'] = $i === array_key_last($payments) ? $baseLeft : $toBase($p['amount']);
            $baseLeft -= $p['base'];
        }
        unset($p);

        return DB::transaction(function () use ($kind, $data, $date, $year, $wh, $currency, $usd, $rate, $customer, $lines, $services, $subtotal, $discount, $total, $totalBase, $discountBase, $payments, $credit, $user, $uuid, $delivery, $onShift, $seller, $cashFor) {
            $shift = $onShift ?? $this->shifts->ensureOpen($user, $wh->branch_id);
            // دولار الكاشير يُتابع مع ورديته ويُجرد عند إقفالها
            if (collect($payments)->contains(fn ($p) => $p['account'] && \App\Services\Finance\CashBoxService::isPersonalUsd($p['account']))) {
                $this->shifts->attachUsd($shift);
            }
            $due = $credit > 0 ? (($data['due_date'] ?? null) ?: Carbon::parse($date)->addDays($customer->payment_days)->toDateString()) : null;
            $inv = SalesInvoice::create([
                'number' => sprintf('%s-%s-%05d', SalesInvoice::KINDS[$kind][1], $year->start_date->format('Y'), NumberSequence::next("sale.{$kind}.{$year->id}")),
                'kind' => $kind, 'status' => 'posted', 'invoice_date' => $date, 'due_date' => $due,
                'customer_id' => $customer?->id, 'customer_name' => $customer ? null : (trim((string) ($data['customer_name'] ?? '')) ?: null),
                'customer_phone' => $customer ? null : (trim((string) ($data['customer_phone'] ?? '')) ?: null),
                'currency_code' => $currency, 'fx_rate' => $rate, 'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id,
                'subtotal' => Money::fromMinor($subtotal), 'discount' => Money::fromMinor($discount), 'total' => Money::fromMinor($total),
                'total_base' => Money::fromMinor($totalBase), 'credit_amount' => Money::fromMinor($credit),
                'seller_id' => $seller->id, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id, 'shift_id' => $shift->id,
                'client_uuid' => $uuid,
            ]);
            foreach ($services as $sv) {
                $inv->services()->create(['service_type' => $sv['type'], 'description' => $sv['description'], 'amount' => Money::fromMinor($sv['total']),
                    'net_total' => Money::fromMinor($sv['net']), 'employee_id' => $sv['tech']?->id, 'share_rate' => $sv['rate'], 'share_amount' => Money::fromMinor($sv['share']),
                    'share_paid' => $sv['pay_share'] && $sv['share'] > 0]);
            }

            $cost = 0;
            foreach ($lines as $l) {
                $costs = $this->inventory->issue($l['item'], $wh, $l['qty'], $date, 'sale', 'sales_invoice', $inv->id, [
                    'document_number' => $inv->number, 'party_type' => $customer ? 'customer' : null, 'party_id' => $customer?->id,
                    'party_name' => $inv->partyName(), 'unit_price' => Money::fromMinor((int) round($l['base'] / $l['qty'])),
                ]);
                $lineCost = InventoryService::official($costs, $date);
                $cost += $lineCost;
                $line = $inv->lines()->create([
                    'item_id' => $l['item']->id, 'qty' => $l['qty'], 'unit_price' => Money::fromMinor($l['unit']),
                    'line_total' => Money::fromMinor($l['total']), 'net_total' => Money::fromMinor($l['net']), 'line_base' => Money::fromMinor($l['base']),
                    'unit_cost' => Money::fromMinor((int) round($lineCost / $l['qty'])), 'cost_total' => Money::fromMinor($lineCost), 'imei' => $l['imei'],
                ]);
                app(WarrantyService::class)->register($inv, $line, $l['item']);
            }
            foreach ($payments as $p) {
                $inv->payments()->create(['method' => $p['method'], 'account_id' => $p['account']?->id ?? ($p['method'] === 'credit' ? $customer->account_id : null), 'reference' => $p['reference'],
                    'amount' => Money::fromMinor($p['amount']), 'amount_base' => Money::fromMinor($p['base']),
                    'fx_amount' => isset($p['fx']) ? Money::fromMinor($p['fx']) : null, 'fx_rate' => $p['fx_rate'] ?? null,
                    'machine_branch_id' => ($p['machine'] ?? null)?->id]);
            }

            $journal = [];
            foreach ($payments as $p) {
                $acc = $p['method'] === 'credit' ? $customer->account : $p['account'];
                $memo = SalesInvoice::METHODS[$p['method']].($p['reference'] ? ' — '.$p['reference'] : '');
                if ($p['method'] === 'change') {
                    $journal[] = ['account' => $acc, 'credit' => Money::fromMinor(-$p['base']), 'memo' => $memo];

                    continue;
                }
                if ($p['method'] === 'usd') {
                    $memo .= ' '.Money::fromMinor($p['fx']).' $ × '.rtrim(rtrim($p['fx_rate'], '0'), '.');
                }
                if ($p['machine'] ?? null) {
                    $memo .= ' — ماكينة '.$p['machine']->name;
                }
                $journal[] = ['account' => $acc, 'debit' => Money::fromMinor($p['base']), 'memo' => $memo]
                    + (($p['machine'] ?? null) ? ['branch_id' => $p['machine']->id] : [])
                    + ($usd ? ['fx_debit' => Money::fromMinor($p['amount']), 'fx_rate' => $rate] : [])
                    + ($p['method'] === 'usd' ? ['fx_debit' => Money::fromMinor($p['fx']), 'fx_rate' => $p['fx_rate']] : []);
            }
            if ($discountBase > 0) {
                $journal[] = ['account' => 'sales_discount', 'debit' => Money::fromMinor($discountBase)];
            }
            // الإيراد بالإجمالي قبل الخصم: الأصناف إلى المبيعات، والخدمات إلى حساب إيرادها
            $servicesGross = 0;
            foreach ($services as $sv) {
                $servicesGross += $sv['total'];
                $journal[] = ['account' => SalesInvoiceService::TYPES[$sv['type']][1], 'credit' => Money::fromMinor($sv['total']), 'memo' => $sv['description']];
            }
            if ($totalBase + $discountBase - $servicesGross > 0) {
                $journal[] = ['account' => $kind === 'wholesale' ? 'sales_wholesale' : 'sales_retail', 'credit' => Money::fromMinor($totalBase + $discountBase - $servicesGross)];
            }
            // نصيب الفني: مصروف أجور فنيين / مستحقات الفني (تُصرف مع المرتب)
            foreach ($services as $sv) {
                if ($sv['share'] > 0) {
                    $journal[] = ['account' => 'exp_technicians', 'debit' => Money::fromMinor($sv['share']), 'memo' => "نصيب {$sv['tech']->name} — {$sv['description']}"];
                    $journal[] = ['account_id' => $sv['tech']->payable_account_id, 'credit' => Money::fromMinor($sv['share']), 'memo' => "نصيب الفني — {$sv['description']}"];
                    if ($sv['pay_share']) {
                        // صُرف نقداً من خزينة الكاشير الآن (مهما كانت طريقة دفع الزبون) — يُفحص رصيد الخزينة
                        $journal[] = ['account_id' => $sv['tech']->payable_account_id, 'debit' => Money::fromMinor($sv['share']), 'memo' => "صرف نصيب {$sv['tech']->name} نقداً"];
                        $journal[] = ['account' => $cashFor(null), 'credit' => Money::fromMinor($sv['share']), 'memo' => "نصيب الفني {$sv['tech']->name} نقداً — {$sv['description']}"];
                    }
                }
            }
            if ($cost > 0) {
                $journal[] = ['account' => 'cogs', 'debit' => Money::fromMinor($cost)];
                $journal[] = ['account' => "inventory.branch.{$wh->branch_id}", 'credit' => Money::fromMinor($cost)];
            }
            $entry = $this->journal->post([
                'entry_date' => $date,
                'description' => "{$inv->kindLabel()} {$inv->number} — {$inv->partyName()}".($credit > 0 ? ($credit === $total ? ' (آجل)' : ' (جزء آجل)') : ''),
                'reference' => $inv->number, 'branch_id' => $wh->branch_id, 'source_type' => 'sale', 'source_id' => $inv->id, 'lines' => $journal,
                'shift_id' => $shift->opening_cash !== null ? $shift->id : null,
            ], ['exact' => true]);
            $inv->update(['cost_total' => Money::fromMinor($cost), 'journal_entry_id' => $entry->id]);
            if ($delivery) {
                $d = $data['delivery'] ?? [];
                $fee = isset($d['fee']) && $d['fee'] !== '' ? Money::toMinor($d['fee']) : Money::toMinor($delivery->default_fee);
                \App\Models\DeliveryOrder::create([
                    'sales_invoice_id' => $inv->id, 'delivery_company_id' => $delivery->id, 'branch_id' => $wh->branch_id,
                    'recipient_name' => trim((string) ($d['recipient_name'] ?? '')) ?: $inv->partyName(),
                    'recipient_phone' => trim((string) ($d['recipient_phone'] ?? '')) ?: ($customer?->phone ?? $inv->customer_phone),
                    'address' => trim((string) ($d['address'] ?? '')) ?: null, 'tracking' => trim((string) ($d['tracking'] ?? '')) ?: null,
                    'amount' => Money::fromMinor($totalBase), 'fee' => Money::fromMinor(min($fee, $totalBase)), 'status' => 'pending',
                ]);
            }
            AuditLog::record('sale.post', "{$inv->kindLabel()} {$inv->number}".($onShift ? " — فاتورة منسية أُضيفت على الوردية {$onShift->number} ({$seller->name})" : ''), $inv, ['total' => $inv->total, 'currency' => $currency]);

            return $inv->load('lines.item', 'payments', 'services');
        });
    }

    private function deliveryCompany(array $data, User $user): \App\Models\DeliveryCompany
    {
        if (! $user->can('delivery.manage')) {
            throw new AccountingException('ليست لديك صلاحية البيع بالتوصيل.');
        }

        return \App\Models\DeliveryCompany::with('account')->active()->find($data['delivery']['company_id'] ?? 0)
            ?? throw new AccountingException('اختر شركة التوصيل.');
    }

    /** النقد بالدينار يدخل خزينة البائع المستقلة؛ اختيار مصرف (دفع بإيداع مباشر) يبقى كما هو */
    private function cashAccount($id, User $user): Account
    {
        if ($id) {
            $acc = $this->treasury->assertMoneyAccount($id, $user, 'LYD');
            if (! \App\Services\Finance\CashBoxService::isCashBox($acc)) {
                return $acc;
            }
        }

        return $this->boxes->boxFor($user);
    }

    /** النقد بالدولار يدخل خزينة دولار البائع؛ المحاسب والمدير يمكنهما اختيار خزنة أخرى */
    private function usdCashAccount($id, User $user): Account
    {
        if ($id && $user->can('shifts.manage')) {
            return $this->treasury->assertMoneyAccount($id, $user, 'USD');
        }

        return $this->boxes->usdBoxFor($user);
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
