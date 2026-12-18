<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الموارد البشرية: أقساط السلف ودين المشتريات، الحضور والانصراف (اختياري)، والإضافي (اختياري).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->decimal('advance_installment', 18, 3)->default(0);  // قسط السلفة الشهري (0 = حسب نسبة الكشف)
            $t->decimal('customer_installment', 18, 3)->default(0); // قسط دين المشتريات الشهري
            $t->string('work_start', 5)->nullable(); // بداية الدوام لهذا الموظف (فارغ = من الإعدادات)
            $t->string('work_end', 5)->nullable();
        });
        Schema::table('payroll_lines', function (Blueprint $t) {
            $t->decimal('absence_days', 6, 2)->default(0);
            $t->decimal('absence_deduction', 18, 3)->default(0);
            $t->decimal('overtime_hours', 8, 2)->default(0);
            $t->decimal('overtime_amount', 18, 3)->default(0);
        });
        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('date')->index();
            $t->string('status', 10)->default('present'); // present | absent | leave
            $t->string('check_in', 5)->nullable();
            $t->string('check_out', 5)->nullable();
            $t->unsignedInteger('late_minutes')->default(0);
            $t->unsignedInteger('overtime_minutes')->default(0); // ما قبل بداية الدوام وبعد نهايته
            $t->string('notes', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::table('payroll_lines', fn (Blueprint $t) => $t->dropColumn(['absence_days', 'absence_deduction', 'overtime_hours', 'overtime_amount']));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['advance_installment', 'customer_installment', 'work_start', 'work_end']));
    }
};
