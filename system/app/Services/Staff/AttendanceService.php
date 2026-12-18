<?php

namespace App\Services\Staff;

use App\Exceptions\AccountingException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * الحضور والانصراف (يُفعّل من الإعدادات).
 *  التأخير = الحضور بعد بداية الدوام.
 *  الإضافي = الحضور قبل بداية الدوام + الانصراف بعد نهايته (ساعات خارج الدوام).
 *  الغياب يُخصم من المرتب بأجر اليوم، والإجازة لا تُخصم.
 */
class AttendanceService
{
    public static function minutes(?string $t): ?int
    {
        if (! $t || ! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($t), $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** يحسب التأخير والإضافي لسجل حضور */
    public function measure(Employee $e, string $status, ?string $in, ?string $out): array
    {
        if ($status !== 'present') {
            return ['late_minutes' => 0, 'overtime_minutes' => 0];
        }
        $start = self::minutes($e->workStart());
        $end = self::minutes($e->workEnd());
        $i = self::minutes($in);
        $o = self::minutes($out);
        if ($i !== null && $o !== null && $o < $i) {
            $o += 1440; // انصراف بعد منتصف الليل
        }
        $late = $i !== null ? max(0, $i - $start) : 0;
        $over = ($i !== null ? max(0, $start - $i) : 0) + ($o !== null ? max(0, $o - $end) : 0);

        return ['late_minutes' => $late, 'overtime_minutes' => $over];
    }

    /**
     * حفظ كشف يوم كامل.
     *
     * @param  array<int, array{status?:string, check_in?:string|null, check_out?:string|null, notes?:string|null}>  $rows  [employee_id => ...]
     */
    public function saveDay(string $date, array $rows, User $user): int
    {
        $this->assertEnabled();
        $date = Carbon::parse($date)->toDateString();
        if ($date > now()->toDateString()) {
            throw new AccountingException('لا يُسجَّل الحضور لتاريخ قادم.');
        }
        $employees = Employee::whereIn('id', array_keys($rows))->get()->keyBy('id');
        $n = 0;
        DB::transaction(function () use ($date, $rows, $employees, $user, &$n) {
            foreach ($rows as $id => $r) {
                $e = $employees[$id] ?? null;
                if (! $e) {
                    continue;
                }
                $status = $r['status'] ?? '';
                if ($status === '') {
                    Attendance::where('employee_id', $id)->whereDate('date', $date)->delete();

                    continue;
                }
                if (! isset(Attendance::STATUSES[$status])) {
                    throw new AccountingException('حالة حضور غير معروفة.');
                }
                $in = trim((string) ($r['check_in'] ?? '')) ?: null;
                $out = trim((string) ($r['check_out'] ?? '')) ?: null;
                foreach ([$in, $out] as $t) {
                    if ($t !== null && self::minutes($t) === null) {
                        throw new AccountingException("وقت غير صحيح للموظف {$e->name}: اكتبه مثل 08:30.");
                    }
                }
                if ($status !== 'present') {
                    $in = $out = null;
                }
                $this->upsert($id, $date,
                    ['status' => $status, 'check_in' => $in, 'check_out' => $out, 'notes' => $r['notes'] ?? null, 'created_by' => $user->id]
                    + $this->measure($e, $status, $in, $out));
                $n++;
            }
        });

        return $n;
    }

    /** تسجيل الموظف لحضوره أو انصرافه بنفسه (الوقت من الجهاز الخادم) */
    public function punch(User $user, string $type): Attendance
    {
        $this->assertEnabled();
        $e = Employee::active()->where('user_id', $user->id)->first() ?? throw new AccountingException('حسابك غير مربوط بموظف. اطلب من المدير ربطه.');
        $today = now()->toDateString();
        $now = now()->format('H:i');
        $a = Attendance::where('employee_id', $e->id)->whereDate('date', $today)->first();
        if ($type === 'in') {
            if ($a?->check_in) {
                throw new AccountingException("سجّلت حضورك اليوم الساعة {$a->check_in}.");
            }
            $in = $now;
            $out = $a?->check_out;
        } else {
            if (! $a?->check_in) {
                throw new AccountingException('سجّل حضورك أولاً.');
            }
            $in = $a->check_in;
            $out = $now;
        }

        return $this->upsert($e->id, $today,
            ['status' => 'present', 'check_in' => $in, 'check_out' => $out, 'created_by' => $user->id] + $this->measure($e, 'present', $in, $out));
    }

    /** حفظ سجل اليوم: تعديل الموجود (المطابقة بالتاريخ فقط) أو إنشاء جديد */
    private function upsert(int $employeeId, string $date, array $values): Attendance
    {
        $a = Attendance::where('employee_id', $employeeId)->whereDate('date', $date)->first();
        if ($a) {
            $a->update($values);

            return $a;
        }

        return Attendance::create(['employee_id' => $employeeId, 'date' => $date] + $values);
    }

    /** ملخص شهر لكل موظف: [employee_id => [present, absent, leave, late_minutes, overtime_minutes]] */
    public function monthSummary(string $month): array
    {
        $from = Carbon::parse("{$month}-01");
        $out = [];
        foreach (Attendance::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $from->copy()->endOfMonth()->toDateString())->get() as $a) {
            $s = &$out[$a->employee_id];
            $s ??= ['present' => 0, 'absent' => 0, 'leave' => 0, 'late_minutes' => 0, 'overtime_minutes' => 0];
            $s[$a->status]++;
            $s['late_minutes'] += $a->late_minutes;
            $s['overtime_minutes'] += $a->overtime_minutes;
            unset($s);
        }

        return $out;
    }

    private function assertEnabled(): void
    {
        if (! Attendance::enabled()) {
            throw new AccountingException('الحضور والانصراف غير مفعّل. فعّله من الإعدادات العامة.');
        }
    }
}
