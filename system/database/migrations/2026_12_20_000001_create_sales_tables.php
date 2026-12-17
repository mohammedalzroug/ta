<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('phone', 30)->index();
            $t->string('currency_code', 3)->default('LYD');
            $t->foreignId('account_id')->constrained('accounts');
            $t->unsignedSmallInteger('payment_days')->default(30);
            $t->decimal('credit_limit', 18, 3)->nullable(); // سقف الدين، فارغ = بلا سقف
            $t->string('address')->nullable();
            $t->string('notes', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('sales_invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->string('kind', 12); // pos | wholesale
            $t->string('status', 12)->default('posted');
            $t->date('invoice_date')->index();
            $t->date('due_date')->nullable();
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->string('customer_name', 150)->nullable(); // زبون نقدي بدون حساب
            $t->string('customer_phone', 30)->nullable();
            $t->string('currency_code', 3)->default('LYD');
            $t->decimal('fx_rate', 12, 4)->default(1);
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->decimal('subtotal', 18, 3);
            $t->decimal('discount', 18, 3)->default(0);
            $t->decimal('total', 18, 3);
            $t->decimal('total_base', 18, 3);
            $t->decimal('credit_amount', 18, 3)->default(0); // الجزء الآجل بعملة الفاتورة
            $t->decimal('cost_total', 18, 3)->default(0);
            $t->foreignId('seller_id')->nullable()->constrained('users');
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['branch_id', 'invoice_date']);
        });

        Schema::create('sales_invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 3);
            $t->decimal('line_total', 18, 3);
            $t->decimal('net_total', 18, 3);   // بعد توزيع خصم الفاتورة
            $t->decimal('line_base', 18, 3);   // net بالدينار
            $t->decimal('unit_cost', 18, 3)->default(0);
            $t->decimal('cost_total', 18, 3)->default(0);
            $t->text('imei')->nullable();
        });

        Schema::create('sales_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $t->string('method', 12); // cash | card | transfer | credit
            $t->foreignId('account_id')->nullable()->constrained('accounts');
            $t->decimal('amount', 18, 3);
            $t->decimal('amount_base', 18, 3);
        });

        Schema::create('sales_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('return_date')->index();
            $t->foreignId('sales_invoice_id')->nullable()->constrained();
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->string('customer_name', 150)->nullable();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->string('refund_type', 10); // cash | credit
            $t->foreignId('refund_account_id')->nullable()->constrained('accounts');
            $t->string('currency_code', 3)->default('LYD');
            $t->decimal('fx_rate', 12, 4)->default(1);
            $t->decimal('total', 18, 3);
            $t->decimal('total_base', 18, 3);
            $t->decimal('cost_total', 18, 3)->default(0);
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('sales_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_line_id')->nullable()->constrained();
            $t->foreignId('item_id')->constrained();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 3);
            $t->decimal('line_total', 18, 3);
            $t->decimal('line_base', 18, 3);
            $t->decimal('cost', 18, 3);
            $t->text('imei')->nullable();
        });

        Schema::create('customer_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('receipt_date');
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('account_id')->constrained('accounts');
            $t->string('currency_code', 3);
            $t->decimal('amount', 18, 3);
            $t->decimal('fx_rate', 12, 4)->default(1);
            $t->decimal('received_base', 18, 3);
            $t->decimal('customer_base', 18, 3);
            $t->decimal('fx_diff', 18, 3)->default(0); // موجب = خسارة
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('notes', 500)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        // مردود المشتريات يمكن أن يكون حراً بدون فاتورة
        Schema::table('purchase_returns', fn (Blueprint $t) => $t->foreignId('purchase_invoice_id')->nullable()->change());
        Schema::table('purchase_return_lines', fn (Blueprint $t) => $t->foreignId('purchase_invoice_line_id')->nullable()->change());
    }

    public function down(): void
    {
        foreach (['customer_receipts', 'sales_return_lines', 'sales_returns', 'sales_payments', 'sales_invoice_lines', 'sales_invoices', 'customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
