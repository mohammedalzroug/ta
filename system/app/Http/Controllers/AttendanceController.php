<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\Staff\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    /** كشف حضور يوم، وملخص الشهر */
    public function index(Request $request, AttendanceService $service)
    {
        $date = Carbon::parse($request->query('date', now()->toDateString()))->toDateString();
        $month = substr($date, 0, 7);
        $ids = $request->user()->allowedBranchIds();
        $employees = Employee::active()->when($ids, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)))
            ->orderBy('name')->get();

        return view('staff.attendance.index', [
            'date' => $date, 'month' => $month, 'employees' => $employees,
            'records' => Attendance::whereDate('date', $date)->whereIn('employee_id', $employees->pluck('id'))->get()->keyBy('employee_id'),
            'summary' => $service->monthSummary($month),
            'enabled' => Attendance::enabled(),
        ]);
    }

    public function store(Request $request, AttendanceService $service)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.status' => 'nullable|in:present,absent,leave',
            'rows.*.check_in' => 'nullable|string|max:5',
            'rows.*.check_out' => 'nullable|string|max:5',
            'rows.*.notes' => 'nullable|string|max:200',
        ]);
        $n = $service->saveDay($data['date'], $data['rows'], $request->user());

        return redirect()->route('attendance.index', ['date' => $data['date']])->with('success', "تم حفظ حضور {$n} موظف ليوم {$data['date']}.");
    }

    public function punch(Request $request, AttendanceService $service)
    {
        $type = $request->validate(['type' => 'required|in:in,out'])['type'];
        $a = $service->punch($request->user(), $type);

        return back()->with('success', $type === 'in'
            ? "تم تسجيل حضورك الساعة {$a->check_in}".($a->late_minutes ? " (تأخير {$a->late_minutes} دقيقة)" : '').'.'
            : "تم تسجيل انصرافك الساعة {$a->check_out}".($a->overtime_minutes ? " (إضافي {$a->overtime_minutes} دقيقة)" : '').'.');
    }
}
