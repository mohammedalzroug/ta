<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة الثامنة: خزينة لكل مستخدم، تسليم الوردية وإقفالها من المحاسب،
 * التوصيل وتحصيله، ومتابعة أجهزة الصيانة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('cash_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });
        Schema::table('journal_entries', function (Blueprint $t) {
            $t->foreignId('shift_id')->nullable()->index();
        });
        Schema::table('shifts', function (Blueprint $t) {
            $t->decimal('opening_cash', 18, 3)->nullable();
            $t->decimal('declared_cash', 18, 3)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->decimal('transferred', 18, 3)->nullable();
            $t->decimal('float_left', 18, 3)->nullable();
            $t->foreignId('revenue_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });

        Schema::create('delivery_companies', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->foreignId('account_id')->constrained('accounts');
            $t->decimal('default_fee', 18, 3)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });
        Schema::create('delivery_settlements', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('settle_date');
            $t->foreignId('delivery_company_id')->constrained('delivery_companies');
            $t->foreignId('account_id')->constrained('accounts');
            $t->decimal('gross', 18, 3);
            $t->decimal('fee', 18, 3)->default(0);
            $t->decimal('net', 18, 3);
            $t->string('notes', 255)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('delivery_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained('sales_invoices');
            $t->foreignId('delivery_company_id')->constrained('delivery_companies');
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('recipient_name', 120)->nullable();
            $t->string('recipient_phone', 30)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('tracking', 60)->nullable();
            $t->decimal('amount', 18, 3);
            $t->decimal('fee', 18, 3)->default(0);
            $t->string('status', 20)->default('pending')->index(); // pending, delivered, settled, returned
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('delivery_settlement_id')->nullable()->constrained('delivery_settlements')->nullOnDelete();
            $t->foreignId('sales_return_id')->nullable()->constrained('sales_returns')->nullOnDelete();
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('maintenance_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $t->string('customer_name', 120)->nullable();
            $t->string('customer_phone', 30)->nullable();
            $t->string('device', 150);
            $t->string('imei', 60)->nullable();
            $t->text('problem');
            $t->string('accessories', 255)->nullable();
            $t->string('condition', 255)->nullable();
            $t->string('passcode', 60)->nullable();
            $t->decimal('estimate', 18, 3)->nullable();
            $t->date('promised_date')->nullable();
            $t->foreignId('technician_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->text('diagnosis')->nullable();
            $t->string('status', 20)->default('received')->index(); // received, in_progress, waiting_parts, ready, delivered, returned, cancelled
            $t->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('maintenance_job_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('maintenance_job_id')->constrained('maintenance_jobs')->cascadeOnDelete();
            $t->string('status', 20)->nullable();
            $t->string('note', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_job_logs');
        Schema::dropIfExists('maintenance_jobs');
        Schema::dropIfExists('delivery_orders');
        Schema::dropIfExists('delivery_settlements');
        Schema::dropIfExists('delivery_companies');
        Schema::table('shifts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('revenue_account_id');
            $t->dropColumn(['opening_cash', 'declared_cash', 'submitted_at', 'transferred', 'float_left']);
        });
        Schema::table('journal_entries', fn (Blueprint $t) => $t->dropColumn('shift_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('cash_account_id'));
    }
};
