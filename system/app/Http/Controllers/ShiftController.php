<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Shift;
use App\Services\Purchasing\TreasuryService;
use App\Services\Staff\ShiftService;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAny(['shifts.close', 'shifts.manage']), 403);
        $all = $user->can('shifts.manage');
        $ids = $user->allowedBranchIds();
        $shifts = Shift::with('user', 'branch', 'cashAccount')
            ->when(! $all, fn ($q) => $q->where('user_id', $user->id))
            ->when($ids, fn ($q) => $q->whereIn('branch_id', $ids))
            ->when($request->query('status'), fn ($q, $v) => $v === 'pending' ? $q->whereIn('status', ['open', 'submitted']) : $q->where('status', $v))
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->orderByRaw("CASE status WHEN 'submitted' THEN 0 WHEN 'open' THEN 1 ELSE 2 END")->orderByDesc('id')->paginate(per_page(30))->withQueryString();

        return view('staff.shifts.index', compact('shifts', 'all'));
    }

    /** ورديتي الحالية: ملخصها وجرد الصندوق وإقفالها */
    public function current(Request $request, ShiftService $service, TreasuryService $treasury)
    {
        $shift = Shift::openFor($request->user());
        if (! $shift) {
            return view('staff.shifts.none', ['boxes' => $treasury->moneyAccounts($request->user(), 'LYD')]);
        }

        return redirect()->route('shifts.show', $shift);
    }

    public function open(Request $request, ShiftService $service)
    {
        $data = $request->validate(['cash_account_id' => 'nullable|integer']);
        $shift = $service->open($request->user(), null, $data['cash_account_id'] ?? null);

        return redirect()->route('shifts.show', $shift)->with('success', "تم فتح الوردية {$shift->number}.");
    }

    public function show(Request $request, Shift $shift, ShiftService $service)
    {
        $this->authorizeShift($request, $shift);

        return view('staff.shifts.show', [
            'shift' => $shift->load('user', 'branch', 'cashAccount', 'closer', 'journalEntry', 'commissions.rule'),
            'summary' => $shift->status === 'closed' ? $shift->summary : $service->summary($shift), // المسلّمة تُحسب من جديد لتظهر تعديلات المحاسب
            'employee' => Employee::forUser($shift->user),
            'invoices' => $request->user()->can('shifts.manage') ? $shift->invoices()->with('payments', 'customer')->orderByDesc('id')->get() : collect(),
        ]);
    }

    public function close(Request $request, Shift $shift, ShiftService $service)
    {
        $this->authorizeShift($request, $shift);
        $data = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'counted_usd' => 'nullable|numeric|min:0',
            'float_left' => 'nullable|numeric|min:0',
            'shortage_to' => 'nullable|in:employee,expense',
            'notes' => 'nullable|string|max:500',
        ]);
        $service->close($shift, $data, $request->user());

        return redirect()->route('shifts.show', $shift)->with('success', "تم إقفال الوردية {$shift->number} وترحيل الإيراد.");
    }

    public function submit(Request $request, Shift $shift, ShiftService $service)
    {
        $this->authorizeShift($request, $shift);
        $data = $request->validate(['declared_cash' => 'nullable|numeric|min:0', 'declared_usd' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:500']);
        $service->submit($shift, $data, $request->user());
        if (in_array($request->input('back'), ['pos', 'wholesale'], true)) {
            return redirect()->route('sales.create', $request->input('back'))->with('success', "تم تسليم الوردية {$shift->number} للمحاسب. بيعك التالي يفتح وردية اليوم.");
        }

        return redirect()->route('shifts.show', $shift)->with('success', "تم تسليم الوردية {$shift->number} للمحاسب.");
    }

    public function adjust(Request $request, Shift $shift, ShiftService $service)
    {
        $this->authorizeShift($request, $shift);
        $data = $request->validate(['from' => 'required|in:cash,card,transfer', 'to' => 'required|in:cash,card,transfer',
            'amount' => 'required|numeric|gt:0', 'note' => 'nullable|string|max:200']);
        $service->correctMethod($shift, $data, $request->user());

        return redirect()->route('shifts.show', $shift)->with('success', 'تم تسجيل تصحيح طريقة الدفع.');
    }

    private function authorizeShift(Request $request, Shift $shift): void
    {
        $user = $request->user();
        abort_unless($shift->user_id === $user->id || $user->can('shifts.manage'), 403);
        $ids = $user->allowedBranchIds();
        abort_if($ids && ! in_array($shift->branch_id, $ids, true), 403);
    }
}
