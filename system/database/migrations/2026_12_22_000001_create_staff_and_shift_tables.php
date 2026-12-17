<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المرحلة 5: الموظفون والفنيون، الخدمات في فاتورة البيع، الورديات، عمولات البيع */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('phone', 30)->nullable();
            $t->string('job_title', 100)->nullable();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->foreignId('user_id')->nullable()->unique()->constrained();
            $t->decimal('base_salary', 18, 3)->default(0);
            $t->boolean('is_technician')->default(false);
            $t->decimal('technician_rate', 5, 2)->default(0); // نسبة الفني من قيمة الخدمة %
            $t->foreignId('payable_account_id')->constrained('accounts');   // مرتبات ومستحقات (دائن)
            $t->foreignId('advance_account_id')->constrained('accounts');   // سلف (مدين)
            $t->foreignId('shortage_account_id')->constrained('accounts');  // عجز خزينة (مدين)
            $t->foreignId('customer_id')->nullable()->constrained();        // حسابه كعميل (مشترياته بالآجل)
            $t->date('hired_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('cash_account_id')->constrained('accounts');
            $t->string('status', 10)->default('open'); // open | closed
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->date('close_date')->nullable();
            $t->decimal('expected_cash', 18, 3)->nullable();
            $t->decimal('counted_cash', 18, 3)->nullable();
            $t->decimal('difference', 18, 3)->default(0); // موجب = زيادة، سالب = عجز
            $t->string('shortage_to', 10)->nullable();    // employee | expense
            $t->decimal('commission', 18, 3)->default(0);
            $t->json('summary')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        Schema::table('sales_invoices', fn (Blueprint $t) => $t->foreignId('shift_id')->nullable()->constrained());
        Schema::table('sales_returns', fn (Blueprint $t) => $t->foreignId('shift_id')->nullable()->constrained());
        Schema::table('customer_receipts', fn (Blueprint $t) => $t->foreignId('shift_id')->nullable()->constrained());

        Schema::create('sales_invoice_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $t->string('service_type', 20); // installation | maintenance | software
            $t->string('description', 200);
            $t->decimal('amount', 18, 3);
            $t->decimal('net_total', 18, 3); // بعد توزيع الخصم
            $t->foreignId('employee_id')->nullable()->constrained();
            $t->decimal('share_rate', 5, 2)->default(0);
            $t->decimal('share_amount', 18, 3)->default(0);
        });

        Schema::create('commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->json('category_ids');
            $t->decimal('daily_target', 18, 3)->default(0);
            $t->decimal('rate', 5, 2);
            $t->string('basis', 10)->default('all'); // all = كل المبيعات بعد بلوغ الهدف، excess = الزيادة فقط
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('shift_commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $t->foreignId('commission_rule_id')->constrained();
            $t->foreignId('employee_id')->nullable()->constrained();
            $t->decimal('sales', 18, 3);
            $t->decimal('target', 18, 3);
            $t->decimal('rate', 5, 2);
            $t->decimal('amount', 18, 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_commissions');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('sales_invoice_services');
        foreach (['customer_receipts', 'sales_returns', 'sales_invoices'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('shift_id');
            });
        }
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('employees');
    }
};
