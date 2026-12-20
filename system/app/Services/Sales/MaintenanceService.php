<?php

namespace App\Services\Sales;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Item;
use App\Models\MaintenanceJob;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\NumberSequence;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * متابعة أجهزة الصيانة: استلام ← فحص وصيانة (الفني) ← جاهز ← تسليم للزبون.
 * عند التسليم تُنشأ فاتورة مبيعات عادية: خدمة صيانة (مع نصيب الفني) + قطع الغيار من المخزون،
 * فتمر بنفس القيود والخزينة والوردية. الإرجاع دون إصلاح لا يُنشئ فاتورة.
 */
class MaintenanceService
{
    public function __construct(private SalesService $sales) {}

    public function receive(array $data, User $user): MaintenanceJob
    {
        $customer = ! empty($data['customer_id']) ? (Customer::find($data['customer_id']) ?? throw new AccountingException('العميل غير موجود.')) : null;
        $name = trim((string) ($data['customer_name'] ?? ''));
        $phone = trim((string) ($data['customer_phone'] ?? ''));
        if (! $customer && $name === '') {
            throw new AccountingException('أدخل اسم الزبون أو اختر العميل.');
        }
        if (! $customer && $phone === '') {
            throw new AccountingException('أدخل هاتف الزبون للتواصل عند جاهزية الجهاز.');
        }
        if (trim((string) ($data['device'] ?? '')) === '' || trim((string) ($data['problem'] ?? '')) === '') {
            throw new AccountingException('أدخل نوع الجهاز ووصف العطل.');
        }
        $tech = $this->technician($data['technician_id'] ?? null);
        $type = isset(MaintenanceJob::TYPES[$data['job_type'] ?? '']) ? $data['job_type'] : 'maintenance';
        $branchId = $user->branch_id ?: \App\Models\Branch::orderBy('id')->value('id');

        return DB::transaction(function () use ($data, $user, $customer, $name, $phone, $tech, $branchId, $type) {
            $job = MaintenanceJob::create([
                'number' => sprintf('MJ-%s-%05d', now()->format('Y'), NumberSequence::next('maintenance.'.now()->format('Y'))),
                'job_type' => $type, 'branch_id' => $branchId, 'customer_id' => $customer?->id,
                'customer_name' => $customer ? null : $name, 'customer_phone' => $customer ? null : $phone,
                'device' => trim($data['device']), 'imei' => trim((string) ($data['imei'] ?? '')) ?: null, 'problem' => trim($data['problem']),
                'accessories' => $data['accessories'] ?? null, 'condition' => $data['condition'] ?? null, 'passcode' => $data['passcode'] ?? null,
                'estimate' => isset($data['estimate']) && $data['estimate'] !== '' ? Money::normalize($data['estimate']) : null,
                'promised_date' => $data['promised_date'] ?? null, 'technician_id' => $tech?->id, 'status' => 'received', 'created_by' => $user->id,
            ]);
            $job->logs()->create(['status' => 'received', 'note' => 'استلام الجهاز — '.$job->typeLabel().($tech ? " — الفني {$tech->name}" : ''), 'user_id' => $user->id, 'created_at' => now()]);
            AuditLog::record('maintenance.receive', "استلام جهاز {$job->typeLabel()} {$job->number}", $job);

            return $job;
        });
    }

    /** تحديث الحالة والتشخيص والفني والتقدير */
    public function update(MaintenanceJob $job, array $data, User $user): MaintenanceJob
    {
        if (! $job->isActive()) {
            throw new AccountingException('الجهاز '.$job->statusLabel().'، لا يمكن تعديله.');
        }
        $status = $data['status'] ?? $job->status;
        if (! in_array($status, MaintenanceJob::WORK_STATUSES, true)) {
            throw new AccountingException('حالة غير صحيحة.');
        }
        $changes = ['status' => $status];
        if (array_key_exists('diagnosis', $data)) {
            $changes['diagnosis'] = $data['diagnosis'];
        }
        if (array_key_exists('estimate', $data)) {
            $changes['estimate'] = $data['estimate'] !== null && $data['estimate'] !== '' ? Money::normalize($data['estimate']) : null;
        }
        if (array_key_exists('technician_id', $data) && $user->can('maintenance.receive')) {
            $changes['technician_id'] = $this->technician($data['technician_id'])?->id;
        }
        if (! $job->technician_id && empty($changes['technician_id'])
            && ($self = Employee::technicians()->where('user_id', $user->id)->first())) {
            $changes['technician_id'] = $self->id; // الفني الذي يعمل على جهاز غير مُسنَد يُسنَد إليه تلقائياً
        }
        if ($status === 'ready' && $job->status !== 'ready') {
            $changes['ready_at'] = now();
        }
        $note = trim((string) ($data['note'] ?? ''));

        return DB::transaction(function () use ($job, $changes, $note, $user, $status) {
            $old = $job->status;
            $job->update($changes);
            if ($old !== $status || $note !== '') {
                $job->logs()->create(['status' => $status, 'note' => $note ?: null, 'user_id' => $user->id, 'created_at' => now()]);
            }

            return $job;
        });
    }

    /**
     * تسليم الجهاز للزبون مع فاتورة: أجرة الصيانة + القطع.
     *
     * @param  array{amount?:mixed, warehouse_id?:int, parts?:list<array{item_id?:int, code?:string, qty?:mixed, unit_price?:mixed}>,
     *   payment_method?:string, account_id?:int|null, reference?:string|null, discount?:mixed, notes?:string|null}  $data
     */
    public function deliver(MaintenanceJob $job, array $data, User $user): MaintenanceJob
    {
        if (! in_array($job->status, ['ready', 'in_progress', 'waiting_parts', 'received'], true)) {
            throw new AccountingException('الجهاز '.$job->statusLabel().'.');
        }
        $amount = Money::toMinor(($data['amount'] ?? 0) ?: 0);
        $parts = [];
        foreach ($data['parts'] ?? [] as $p) {
            $code = trim((string) ($p['code'] ?? ''));
            if (empty($p['item_id']) && $code === '') {
                continue;
            }
            $item = ! empty($p['item_id']) ? Item::find($p['item_id']) : Item::findByCode($code);
            if (! $item) {
                throw new AccountingException("القطعة «{$code}» غير موجودة في الأصناف.");
            }
            $parts[] = ['item_id' => $item->id, 'qty' => ($p['qty'] ?? 1) ?: 1] + (isset($p['unit_price']) && $p['unit_price'] !== '' ? ['unit_price' => $p['unit_price']] : []);
        }
        if ($amount < 0) {
            throw new AccountingException('أجرة الصيانة غير صحيحة.');
        }

        if (! empty($data['technician_id'])) {
            $job->update(['technician_id' => $this->technician($data['technician_id'])->id]);
            $job->load('technician');
        }

        return DB::transaction(function () use ($job, $data, $user, $amount, $parts) {
            $invoice = null;
            if ($amount > 0 || $parts) {
                $tech = $job->technician;
                $wh = Warehouse::allowedFor($user)->find($data['warehouse_id'] ?? null)
                    ?? Warehouse::allowedFor($user)->where('branch_id', $job->branch_id)->where('is_default', true)->first()
                    ?? Warehouse::allowedFor($user)->first();
                $method = $data['payment_method'] ?? 'cash';
                $invoice = $this->sales->post('pos', [
                    'invoice_date' => now()->toDateString(), 'warehouse_id' => $wh?->id,
                    'customer_id' => $job->customer_id, 'customer_name' => $job->customer_name, 'customer_phone' => $job->customer_phone,
                    'discount' => $data['discount'] ?? 0,
                    'notes' => "{$job->typeLabel()} {$job->number} — {$job->device}".(! empty($data['notes']) ? ' — '.$data['notes'] : ''),
                    'lines' => $parts,
                    'services' => $amount > 0 ? [['type' => MaintenanceJob::TYPES[$job->job_type][2] ?? 'maintenance', 'description' => "{$job->typeLabel()} {$job->device} ({$job->number})", 'amount' => Money::fromMinor($amount), 'employee_id' => $tech?->id,
                        'pay_share' => ! empty($data['pay_share'])]] : [],
                    'payments' => [['method' => $method, 'amount' => 'AUTO', 'account_id' => $data['account_id'] ?? null, 'reference' => $data['reference'] ?? null]],
                ] , $user);
            }
            $job->update(['status' => 'delivered', 'delivered_at' => now(), 'sales_invoice_id' => $invoice?->id]);
            $job->logs()->create(['status' => 'delivered', 'note' => $invoice ? "التسليم بالفاتورة {$invoice->number}" : 'التسليم دون مقابل (ضمان)', 'user_id' => $user->id, 'created_at' => now()]);
            AuditLog::record('maintenance.deliver', "تسليم جهاز الصيانة {$job->number}", $job);

            return $job;
        });
    }

    /** إرجاع الجهاز للزبون دون إصلاح أو إلغاء الاستلام */
    public function close(MaintenanceJob $job, string $status, ?string $note, User $user): MaintenanceJob
    {
        if (! in_array($status, ['returned', 'cancelled'], true) || ! $job->isActive()) {
            throw new AccountingException('لا يمكن تنفيذ هذا الإجراء على الجهاز.');
        }
        $job->update(['status' => $status, 'delivered_at' => $status === 'returned' ? now() : null]);
        $job->logs()->create(['status' => $status, 'note' => $note, 'user_id' => $user->id, 'created_at' => now()]);

        return $job;
    }

    private function technician($id): ?Employee
    {
        if (! $id) {
            return null;
        }

        return Employee::technicians()->find($id) ?? throw new AccountingException('الفني غير موجود أو موقوف.');
    }
}
