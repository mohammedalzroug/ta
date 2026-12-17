<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المرحلة 6: سندات الصرف والقبض والتحويل والسلف، المرتبات، إعادة تقييم الدولار، إقفال السنة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->string('type', 12); // payment | receipt | transfer | advance
            $t->date('voucher_date')->index();
            $t->foreignId('money_account_id')->constrained('accounts');   // الصندوق/المصرف/الخزنة
            $t->foreignId('counter_account_id')->constrained('accounts'); // المصروف أو الحساب المقابل أو الصندوق المحوَّل إليه
            $t->foreignId('employee_id')->nullable()->constrained();
            $t->string('currency_code', 3)->default('LYD');
            $t->decimal('amount', 18, 3);
            $t->decimal('fx_rate', 12, 4)->default(1);
            $t->decimal('amount_base', 18, 3);
            $t->string('party', 150)->nullable(); // المستفيد أو الدافع
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['type', 'voucher_date']);
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->string('month', 7)->unique(); // YYYY-MM
            $t->string('status', 10)->default('draft'); // draft | posted | paid
            $t->decimal('gross', 18, 3)->default(0);
            $t->decimal('deductions', 18, 3)->default(0);
            $t->decimal('net', 18, 3)->default(0);
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('pay_account_id')->nullable()->constrained('accounts');
            $t->foreignId('pay_entry_id')->nullable()->constrained('journal_entries');
            $t->timestamp('posted_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('payroll_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained();
            $t->decimal('base_salary', 18, 3)->default(0);
            $t->decimal('bonus', 18, 3)->default(0);
            $t->decimal('commissions', 18, 3)->default(0);       // مستحقة مسبقاً من إقفال الورديات
            $t->decimal('technician_shares', 18, 3)->default(0); // مستحقة مسبقاً من فواتير الخدمات
            $t->decimal('gross', 18, 3)->default(0);
            $t->decimal('advance_deduction', 18, 3)->default(0);
            $t->decimal('customer_deduction', 18, 3)->default(0);
            $t->decimal('shortage_deduction', 18, 3)->default(0);
            $t->decimal('penalty', 18, 3)->default(0);
            $t->decimal('net', 18, 3)->default(0);
            $t->string('notes', 200)->nullable();
            $t->unique(['payroll_id', 'employee_id']);
        });

        Schema::create('fx_revaluations', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('reval_date')->index();
            $t->decimal('rate', 12, 4);
            $t->decimal('gain', 18, 3)->default(0);
            $t->decimal('loss', 18, 3)->default(0);
            $t->json('lines');
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::table('fiscal_years', function (Blueprint $t) {
            $t->foreignId('closing_entry_id')->nullable()->constrained('journal_entries');
            $t->foreignId('closed_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_years', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closing_entry_id');
            $t->dropConstrainedForeignId('closed_by');
        });
        Schema::dropIfExists('fx_revaluations');
        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('vouchers');
    }
};
