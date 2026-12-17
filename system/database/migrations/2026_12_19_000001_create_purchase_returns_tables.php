<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('return_date');
            $t->foreignId('purchase_invoice_id')->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->string('refund_type', 10); // supplier | cash
            $t->foreignId('refund_account_id')->nullable()->constrained('accounts');
            $t->string('currency_code', 3);
            $t->decimal('fx_rate', 12, 4)->default(1);
            $t->decimal('total', 18, 3);        // بعملة الفاتورة
            $t->decimal('total_base', 18, 3);   // بالدينار
            $t->decimal('cost_total', 18, 3);   // تكلفة المخزون المصروفة
            $t->decimal('diff', 18, 3)->default(0); // موجب = خسارة
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['purchase_invoice_id']);
            $t->index(['return_date']);
        });

        Schema::create('purchase_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_invoice_line_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 3);
            $t->decimal('line_total', 18, 3);
            $t->decimal('line_base', 18, 3);
            $t->decimal('cost', 18, 3);
            $t->text('imei')->nullable();
        });

        Schema::table('purchase_invoices', function (Blueprint $t) {
            $t->date('cancelled_date')->nullable();
            $t->string('cancel_reason', 300)->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cancelled_by');
            $t->dropColumn(['cancelled_date', 'cancel_reason']);
        });
        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');
    }
};
