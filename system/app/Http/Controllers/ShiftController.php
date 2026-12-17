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
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->orderByRaw("status = 'open' desc")->orderByDesc('id')->paginate(30)->withQueryString();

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
            'summary' => $shift->isOpen() ? $service->summary($shift) : $shift->summary,
            'employee' => Employee::forUser($shift->user),
        ]);
    }

    public function close(Request $request, Shift $shift, ShiftService $service)
    {
        $this->authorizeShift($request, $shift);
        $data = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'shortage_to' => 'nullable|in:employee,expense',
            'notes' => 'nullable|string|max:500',
        ]);
        $service->close($shift, $data, $request->user());

        return redirect()->route('shifts.show', $shift)->with('success', "تم إقفال الوردية {$shift->number}.");
    }

    private function authorizeShift(Request $request, Shift $shift): void
    {
        $user = $request->user();
        abort_unless($shift->user_id === $user->id || $user->can('shifts.manage'), 403);
        $ids = $user->allowedBranchIds();
        abort_if($ids && ! in_array($shift->branch_id, $ids, true), 403);
    }
}
