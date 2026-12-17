<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Services\Finance\PayrollService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function index()
    {
        return view('finance.payroll.index', ['payrolls' => Payroll::withCount('lines')->orderByDesc('month')->paginate(24)]);
    }

    public function store(Request $request, PayrollService $service)
    {
        $data = $request->validate([
            'month' => 'required|string|size:7',
            'advance_pct' => 'nullable|numeric|min:0|max:100',
            'shortage_pct' => 'nullable|numeric|min:0|max:100',
            'customer_pct' => 'nullable|numeric|min:0|max:100',
        ]);
        $p = $service->draft($data['month'], $data, $request->user());

        return redirect()->route('payroll.show', $p)->with('success', "تم إعداد مسودة مرتبات {$p->month}. راجع المكافآت والاستقطاعات ثم رحّل.");
    }

    public function show(Request $request, Payroll $payroll, TreasuryService $treasury)
    {
        return view('finance.payroll.show', [
            'p' => $payroll->load('lines.employee.branch', 'journalEntry', 'payEntry', 'payAccount'),
            'accounts' => $treasury->moneyAccounts($request->user(), 'LYD'),
        ]);
    }

    public function update(Request $request, Payroll $payroll, PayrollService $service)
    {
        $data = $request->validate(['lines' => 'required|array', 'lines.*.*' => 'nullable|string|max:200']);
        $service->update($payroll, $data['lines']);

        return back()->with('success', 'تم حفظ التعديلات وإعادة الحساب.');
    }

    public function post(Request $request, Payroll $payroll, PayrollService $service)
    {
        $service->post($payroll, $request->user());

        return back()->with('success', 'تم ترحيل الكشف: المرتبات مستحقة للموظفين.');
    }

    public function pay(Request $request, Payroll $payroll, PayrollService $service)
    {
        $data = $request->validate(['account_id' => 'required|integer', 'pay_date' => 'required|date']);
        $service->pay($payroll, (int) $data['account_id'], $data['pay_date'], $request->user());

        return back()->with('success', 'تم صرف المرتبات.');
    }

    public function destroy(Payroll $payroll, PayrollService $service)
    {
        $service->delete($payroll);

        return redirect()->route('payroll.index')->with('success', 'تم حذف المسودة.');
    }
}
