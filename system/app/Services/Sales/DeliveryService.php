<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\DeliveryCompany;
use App\Models\DeliveryOrder;
use App\Models\DeliverySettlement;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * البيع بالتوصيل:
 *  - الفاتورة تُرحَّل عادياً (تخرج البضاعة من المخزون) وقيمتها مدينة على حساب شركة التوصيل.
 *  - الطلبية: قيد التوصيل ← وصلت ← تم التحصيل، أو مرتجعة.
 *  - التحصيل: مدين الصندوق/المصرف (الصافي) + مدين عمولة التوصيل / دائن شركة التوصيل (الإجمالي).
 *  - الإرجاع (لم تُسلَّم): مرتجع مبيعات كامل للفاتورة، يُقيَّد لصالح شركة التوصيل وتعود البضاعة للمخزون.
 */
class DeliveryService
{
    public function __construct(private AccountService $accounts, private JournalService $journal, private TreasuryService $treasury, private SalesReturnService $returns) {}

    public function saveCompany(array $data, ?DeliveryCompany $company = null): DeliveryCompany
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new AccountingException('أدخل اسم شركة التوصيل.');
        }
        $fields = ['name' => $name, 'phone' => $data['phone'] ?? null, 'default_fee' => Money::normalize(($data['default_fee'] ?? 0) ?: 0),
            'is_active' => (bool) ($data['is_active'] ?? true), 'notes' => $data['notes'] ?? null];

        return DB::transaction(function () use ($fields, $company, $name) {
            if ($company) {
                $company->update($fields);
                $company->account->update(['name' => "شركة توصيل {$name}"]);
            } else {
                $account = $this->accounts->create(['parent_id' => Account::bySystemKey('delivery_companies')->id, 'name' => "شركة توصيل {$name}",
                    'is_system' => true, 'allow_manual' => true, 'description' => 'قيمة فواتير التوصيل غير المحصلة']);
                $company = DeliveryCompany::create($fields + ['account_id' => $account->id]);
            }
            AuditLog::record('delivery.company', "شركة التوصيل {$company->name}", $company);

            return $company;
        });
    }

    public function markDelivered(DeliveryOrder $order, User $user): void
    {
        if ($order->status !== 'pending') {
            throw new AccountingException('الطلبية ليست قيد التوصيل.');
        }
        $order->update(['status' => 'delivered', 'delivered_at' => now()]);
        AuditLog::record('delivery.delivered', "وصول طلبية الفاتورة {$order->invoice->number}", $order);
    }

    /**
     * تحصيل مبالغ طلبيات من شركة التوصيل.
     *
     * @param  array{settle_date?:string, account_id:int, orders:array<int, array{selected?:mixed, fee?:mixed}>, notes?:string|null}  $data
     */
    public function settle(DeliveryCompany $company, array $data, User $user): DeliverySettlement
    {
        $date = Carbon::parse($data['settle_date'] ?? now())->toDateString();
        $year = $this->journal->assertDateIsOpen($date);
        $money = $this->treasury->assertMoneyAccount($data['account_id'] ?? null, $user, 'LYD');
        $picked = collect($data['orders'] ?? [])->filter(fn ($o) => ! empty($o['selected']));
        if ($picked->isEmpty()) {
            throw new AccountingException('اختر الطلبيات التي استلمت قيمتها.');
        }
        $orders = DeliveryOrder::with('invoice')->where('delivery_company_id', $company->id)->whereIn('id', $picked->keys())->get();
        if ($orders->count() !== $picked->count()) {
            throw new AccountingException('بعض الطلبيات غير موجودة لدى هذه الشركة.');
        }
        $gross = 0;
        $fee = 0;
        $fees = [];
        foreach ($orders as $o) {
            if (! $o->isOpen()) {
                throw new AccountingException("طلبية الفاتورة {$o->invoice->number} {$o->statusLabel()}.");
            }
            $f = Money::toMinor(($picked[$o->id]['fee'] ?? $o->fee) ?: 0);
            $amount = Money::toMinor($o->amount);
            if ($f < 0 || $f > $amount) {
                throw new AccountingException("عمولة التوصيل للفاتورة {$o->invoice->number} غير صحيحة.");
            }
            $fees[$o->id] = $f;
            $gross += $amount;
            $fee += $f;
        }
        $net = $gross - $fee;

        return DB::transaction(function () use ($company, $data, $date, $year, $money, $orders, $gross, $fee, $net, $fees, $user) {
            $s = DeliverySettlement::create([
                'number' => sprintf('DS-%s-%05d', $year->start_date->format('Y'), NumberSequence::next("delivery_settlement.{$year->id}")),
                'settle_date' => $date, 'delivery_company_id' => $company->id, 'account_id' => $money->id,
                'gross' => Money::fromMinor($gross), 'fee' => Money::fromMinor($fee), 'net' => Money::fromMinor($net),
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $lines = [];
            if ($net > 0) {
                $lines[] = ['account' => $money, 'debit' => Money::fromMinor($net), 'memo' => "تحصيل من {$company->name}"];
            }
            if ($fee > 0) {
                $lines[] = ['account' => 'exp_delivery', 'debit' => Money::fromMinor($fee), 'memo' => "عمولة {$company->name}"];
            }
            // ذمة الشركة تُقفل في فرع كل طلبية (حيث سُجّلت عند البيع)
            foreach ($orders->groupBy('branch_id') as $branch => $group) {
                $lines[] = ['account' => $company->account, 'credit' => Money::fromMinor($group->sum(fn ($o) => Money::toMinor($o->amount))),
                    'branch_id' => $branch ?: null, 'memo' => $group->count().' طلبية'];
            }
            $entry = $this->journal->post(['entry_date' => $date, 'description' => "تحصيل التوصيل {$s->number} — {$company->name}", 'reference' => $s->number,
                'branch_id' => $money->branch_id ?? $orders->first()->branch_id,
                'source_type' => 'delivery_settlement', 'source_id' => $s->id, 'lines' => $lines], ['exact' => true]);
            foreach ($orders as $o) {
                $o->update(['status' => 'settled', 'delivery_settlement_id' => $s->id, 'fee' => Money::fromMinor($fees[$o->id]),
                    'delivered_at' => $o->delivered_at ?? now()]);
            }
            $s->update(['journal_entry_id' => $entry->id]);
            AuditLog::record('delivery.settle', "تحصيل التوصيل {$s->number}", $s, ['gross' => $s->gross, 'fee' => $s->fee]);

            return $s;
        });
    }

    /** الطلبية لم تُسلَّم ورجعت البضاعة: مرتجع كامل يُقيَّد لصالح شركة التوصيل */
    public function returnOrder(DeliveryOrder $order, array $data, User $user): DeliveryOrder
    {
        if (! $order->isOpen()) {
            throw new AccountingException('لا يمكن إرجاع طلبية '.$order->statusLabel().'.');
        }
        $inv = $order->invoice()->with('lines')->first();
        if ($inv->services()->exists()) {
            throw new AccountingException('فاتورة فيها خدمات؛ لا تُرجع آلياً.');
        }
        if ($inv->returns()->exists()) {
            throw new AccountingException('على الفاتورة مرتجع سابق؛ عالج الطلبية يدوياً.');
        }

        return DB::transaction(function () use ($order, $inv, $data, $user) {
            $ret = $this->returns->post([
                'return_date' => $data['return_date'] ?? now()->toDateString(), 'sales_invoice_id' => $inv->id, 'warehouse_id' => $inv->warehouse_id,
                'refund_type' => 'account', '_credit_account' => $order->company->account,
                'notes' => 'طلبية توصيل مرتجعة'.(! empty($data['notes']) ? ' — '.$data['notes'] : ''),
                'lines' => $inv->lines->map(fn ($l) => ['invoice_line_id' => $l->id, 'qty' => $l->qty])->all(),
            ], $user);
            // فرق تقريب سعر الوحدة بعد الخصم: يُسوّى حتى يصفر حساب الشركة عن هذه الطلبية
            $diff = Money::toMinor($order->amount) - Money::toMinor($ret->total_base);
            if ($diff !== 0) {
                $this->journal->post(['entry_date' => $ret->return_date->toDateString(), 'description' => "فرق تقريب إرجاع طلبية {$inv->number}",
                    'reference' => $ret->number, 'source_type' => 'delivery_return', 'source_id' => $order->id, 'lines' => [
                        ['account' => 'sales_returns', ($diff > 0 ? 'debit' : 'credit') => Money::fromMinor(abs($diff))],
                        ['account' => $order->company->account, ($diff > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($diff))],
                    ]]);
            }
            $order->update(['status' => 'returned', 'sales_return_id' => $ret->id]);
            AuditLog::record('delivery.return', "إرجاع طلبية الفاتورة {$inv->number}", $order);

            return $order;
        });
    }
}
