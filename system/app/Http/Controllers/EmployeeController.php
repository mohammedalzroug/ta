<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\SalesInvoiceService;
use App\Models\ShiftCommission;
use App\Models\User;
use App\Services\Staff\EmployeeService;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index(Request $request, EmployeeService $service)
    {
        $ids = $request->user()->allowedBranchIds();
        $employees = Employee::with('branch', 'user', 'payableAccount', 'advanceAccount', 'shortageAccount', 'customer.account')
            ->when($ids, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)))
            ->when($request->boolean('technicians'), fn ($q) => $q->where('is_technician', true))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%")->orWhere('code', 'like', "%{$v}%")))
            ->orderByDesc('is_active')->orderBy('name')->get();
        $balances = $employees->mapWithKeys(fn ($e) => [$e->id => $service->balances($e)]);

        return view('staff.employees.index', compact('employees', 'balances'));
    }

    public function create()
    {
        return view('staff.employees.form', $this->formData(new Employee));
    }

    public function store(Request $request, EmployeeService $service)
    {
        $e = $service->create($this->validated($request));

        return redirect()->route('employees.show', $e)->with('success', "تمت إضافة الموظف {$e->name} وإنشاء حساباته.");
    }

    public function show(Request $request, Employee $employee, EmployeeService $service)
    {
        $this->authorizeBranch($request, $employee);
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return view('staff.employees.show', [
            'e' => $employee->load('branch', 'user', 'payableAccount', 'advanceAccount', 'shortageAccount', 'customer'),
            'balances' => $service->balances($employee),
            'services' => SalesInvoiceService::with('invoice')->where('employee_id', $employee->id)
                ->whereHas('invoice', fn ($q) => $q->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to))->latest('id')->get(),
            'commissions' => ShiftCommission::with('shift', 'rule')->where('employee_id', $employee->id)
                ->whereHas('shift', fn ($q) => $q->whereDate('close_date', '>=', $from)->whereDate('close_date', '<=', $to))->latest('id')->get(),
            'from' => $from, 'to' => $to,
        ]);
    }

    public function edit(Request $request, Employee $employee)
    {
        $this->authorizeBranch($request, $employee);

        return view('staff.employees.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee, EmployeeService $service)
    {
        $this->authorizeBranch($request, $employee);
        $service->update($employee, $this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('employees.show', $employee)->with('success', 'تم حفظ بيانات الموظف.');
    }

    private function formData(Employee $e): array
    {
        return ['e' => $e, 'branches' => Branch::orderBy('name')->get(), 'users' => User::orderBy('name')->get()];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'job_title' => 'nullable|string|max:100',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'user_id' => 'nullable|integer',
            'base_salary' => 'nullable|numeric|min:0',
            'is_technician' => 'nullable|boolean',
            'technician_rate' => 'nullable|numeric|min:0|max:100',
            'hired_at' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'advance_installment' => 'nullable|numeric|min:0',
            'customer_installment' => 'nullable|numeric|min:0',
            'work_start' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'work_end' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], ['work_start.regex' => 'اكتب الوقت مثل 09:00', 'work_end.regex' => 'اكتب الوقت مثل 17:00']);
    }

    private function authorizeBranch(Request $request, Employee $e): void
    {
        $ids = $request->user()->allowedBranchIds();
        abort_if($ids && $e->branch_id && ! in_array($e->branch_id, $ids, true), 403);
    }
}
