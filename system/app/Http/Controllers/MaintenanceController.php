<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\MaintenanceJob;
use App\Models\Warehouse;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\MaintenanceService;
use Illuminate\Http\Request;

class MaintenanceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $me = Employee::forUser($user);
        $status = $request->query('status', 'active');
        $jobs = MaintenanceJob::with('technician', 'customer')->allowedFor($user)
            ->when($status === 'active', fn ($q) => $q->whereIn('status', MaintenanceJob::WORK_STATUSES))
            ->when($status !== 'active' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->boolean('mine') && $me, fn ($q) => $q->where('technician_id', $me->id))
            ->when($request->query('technician'), fn ($q, $v) => $q->where('technician_id', $v))
            ->when(isset(MaintenanceJob::TYPES[$request->query('type', '')]), fn ($q) => $q->where('job_type', $request->query('type')))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")
                ->orWhere('customer_name', 'like', "%{$v}%")->orWhere('customer_phone', 'like', "%{$v}%")
                ->orWhere('device', 'like', "%{$v}%")->orWhere('imei', 'like', "%{$v}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%"))))
            ->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'received' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'waiting_parts' THEN 3 ELSE 4 END")
            ->orderByDesc('id')->paginate(per_page(30))->withQueryString();
        $counts = MaintenanceJob::allowedFor($user)->whereIn('status', MaintenanceJob::WORK_STATUSES)
            ->when(isset(MaintenanceJob::TYPES[$request->query('type', '')]), fn ($q) => $q->where('job_type', $request->query('type')))
            ->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $typeCounts = MaintenanceJob::allowedFor($user)->whereIn('status', MaintenanceJob::WORK_STATUSES)
            ->selectRaw('job_type, COUNT(*) n')->groupBy('job_type')->pluck('n', 'job_type');

        return view('sales.maintenance.index', ['jobs' => $jobs, 'counts' => $counts, 'typeCounts' => $typeCounts, 'me' => $me, 'technicians' => Employee::technicians()->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('sales.maintenance.create', [
            'technicians' => Employee::technicians()->orderBy('name')->get(),
            'customers' => Customer::active()->orderBy('name')->get(['id', 'name', 'phone']),
        ]);
    }

    public function store(Request $request, MaintenanceService $service)
    {
        $data = $request->validate([
            'customer_id' => 'nullable|integer', 'customer_name' => 'nullable|string|max:120', 'customer_phone' => 'nullable|string|max:30',
            'job_type' => 'nullable|in:'.implode(',', array_keys(MaintenanceJob::TYPES)), 'device' => 'required|string|max:150', 'imei' => 'nullable|string|max:60', 'problem' => 'required|string|max:2000',
            'accessories' => 'nullable|string|max:255', 'condition' => 'nullable|string|max:255', 'passcode' => 'nullable|string|max:60',
            'estimate' => 'nullable|numeric|min:0', 'promised_date' => 'nullable|date', 'technician_id' => 'nullable|integer',
        ]);
        $job = $service->receive($data, $request->user());

        return redirect()->route('maintenance.show', $job)->with('success', "تم استلام جهاز {$job->typeLabel()} برقم {$job->number}.")->with('print_receipt', true);
    }

    public function show(Request $request, MaintenanceJob $job, TreasuryService $treasury)
    {
        $this->authorizeJob($request, $job);
        $user = $request->user();

        return view('sales.maintenance.show', [
            'job' => $job->load('logs.user', 'technician', 'customer', 'invoice', 'branch', 'creator'),
            'technicians' => Employee::technicians()->orderBy('name')->get(),
            'warehouses' => Warehouse::active()->allowedFor($user)->orderBy('branch_id')->get(),
            'lydAccounts' => collect([app(\App\Services\Finance\CashBoxService::class)->boxFor($user)])
                ->concat($treasury->moneyAccounts($user, 'LYD')->reject(fn ($a) => \App\Services\Finance\CashBoxService::isCashBox($a))),
        ]);
    }

    public function update(Request $request, MaintenanceJob $job, MaintenanceService $service)
    {
        $this->authorizeJob($request, $job);
        abort_unless($request->user()->canAny(['maintenance.work', 'maintenance.receive']), 403);
        $data = $request->validate(['status' => 'required|in:'.implode(',', MaintenanceJob::WORK_STATUSES), 'diagnosis' => 'nullable|string|max:2000',
            'estimate' => 'nullable|numeric|min:0', 'technician_id' => 'nullable|integer', 'note' => 'nullable|string|max:500']);
        $service->update($job, $data, $request->user());

        return back()->with('success', 'تم تحديث حالة الجهاز: '.$job->statusLabel().'.');
    }

    public function deliver(Request $request, MaintenanceJob $job, MaintenanceService $service)
    {
        $this->authorizeJob($request, $job);
        abort_unless($request->user()->can('maintenance.receive') && $request->user()->can('sales.pos'), 403);
        $data = $request->validate([
            'amount' => 'nullable|numeric|min:0', 'discount' => 'nullable|numeric|min:0', 'warehouse_id' => 'nullable|integer',
            'payment_method' => 'required|in:cash,card,transfer,credit', 'account_id' => 'nullable|integer', 'reference' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:300', 'technician_id' => 'nullable|integer', 'pay_share' => 'nullable|boolean',
            'parts' => 'nullable|array', 'parts.*.code' => 'nullable|string|max:60', 'parts.*.qty' => 'nullable|integer|min:1', 'parts.*.unit_price' => 'nullable|numeric|min:0',
        ]);
        $service->deliver($job, $data, $request->user());
        $job->refresh();

        return redirect()->route('maintenance.show', $job)->with('success', 'تم تسليم الجهاز'.($job->invoice ? " بالفاتورة {$job->invoice->number}" : '').'.');
    }

    public function close(Request $request, MaintenanceJob $job, MaintenanceService $service)
    {
        $this->authorizeJob($request, $job);
        $data = $request->validate(['status' => 'required|in:returned,cancelled', 'note' => 'nullable|string|max:500']);
        $service->close($job, $data['status'], $data['note'] ?? null, $request->user());

        return back()->with('success', $job->statusLabel().'.');
    }

    /** إيصال استلام الجهاز للزبون */
    public function receipt(Request $request, MaintenanceJob $job)
    {
        $this->authorizeJob($request, $job);

        return view('sales.maintenance.receipt', ['job' => $job->load('customer', 'branch', 'technician')]);
    }

    private function authorizeJob(Request $request, MaintenanceJob $job): void
    {
        $ids = $request->user()->allowedBranchIds();
        abort_if($ids && ! in_array($job->branch_id, $ids, true), 403);
    }
}
