<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUSES = ['present' => 'حاضر', 'absent' => 'غائب', 'leave' => 'إجازة'];

    protected $fillable = ['employee_id', 'date', 'status', 'check_in', 'check_out', 'late_minutes', 'overtime_minutes', 'notes', 'created_by'];

    protected $casts = ['date' => 'date'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public static function enabled(): bool
    {
        return setting('attendance_enabled', '0') === '1';
    }

    public static function overtimeEnabled(): bool
    {
        return setting('overtime_enabled', '0') === '1';
    }
}
