<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المرحلة 3: الموردون، فواتير المشتريات المحلية والاستيراد، تكاليف الشحن، سداد الموردين، شراء العملة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('phone', 30);
            $table->string('currency_code', 3)->default('LYD'); // LYD محلي | USD خارجي
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('payment_days')->default(30); // مدة السداد الافتراضية للآجل
            $table->string('address', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('kind', 10); // local | import
            $table->string('status', 15); // posted (محلية) | in_transit | received (استيراد)
            $table->date('invoice_date')->index();
            $table->date('due_date')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('supplier_ref', 50)->nullable(); // رقم فاتورة المورد
            $table->string('payment_type', 10); // cash | credit
            $table->foreignId('pay_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('currency_code', 3)->default('LYD');
            $table->decimal('fx_rate', 12, 4)->default(1);
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->decimal('subtotal', 18, 3)->default(0);       // بعملة الفاتورة
            $table->decimal('subtotal_base', 18, 3)->default(0);  // بالدينار بسعر الفاتورة
            $table->decimal('costs_base', 18, 3)->default(0);     // تكاليف الشحن بالدينار
            $table->decimal('total_cost', 18, 3)->default(0);     // تكلفة البضاعة النهائية بالدينار
            $table->date('received_date')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('receive_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'invoice_date']);
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->integer('qty');
            $table->decimal('unit_price', 18, 3);   // بعملة الفاتورة
            $table->decimal('line_total', 18, 3);   // بعملة الفاتورة
            $table->decimal('line_base', 18, 3);    // بالدينار
            $table->decimal('cost_share', 18, 3)->default(0); // نصيب السطر من الشحن بالدينار
            $table->decimal('unit_cost', 18, 3)->default(0);  // تكلفة القطعة النهائية بالدينار
            $table->decimal('total_cost', 18, 3)->default(0);
            $table->decimal('sale_price', 18, 3)->nullable(); // سعر البيع الجديد إن حُدد
            $table->string('imei', 1000)->nullable();
        });

        Schema::create('purchase_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->date('cost_date');
            $table->string('description', 150);
            $table->string('currency_code', 3)->default('LYD');
            $table->decimal('amount', 18, 3);
            $table->decimal('fx_rate', 12, 4)->default(1);
            $table->decimal('amount_base', 18, 3);
            $table->foreignId('pay_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete(); // آجل على شركة شحن
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('payment_date')->index();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('pay_account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('currency_code', 3);
            $table->decimal('amount', 18, 3);          // بعملة المورد
            $table->decimal('paid_base', 18, 3);       // ما خرج من الصندوق/الخزنة بالدينار
            $table->decimal('supplier_base', 18, 3);   // ما خُصم من حساب المورد بالدينار
            $table->decimal('fx_diff', 18, 3)->default(0); // موجب = خسارة فروقات صرف، سالب = ربح
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('currency_exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('exchange_date')->index();
            $table->string('exchanger', 150)->nullable(); // الصراف
            $table->foreignId('pay_account_id')->constrained('accounts')->restrictOnDelete();  // صندوق/مصرف دينار
            $table->foreignId('safe_account_id')->constrained('accounts')->restrictOnDelete(); // خزنة الدولار
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('usd_amount', 18, 3);
            $table->decimal('rate', 12, 4);
            $table->string('status', 10); // pending | received
            $table->date('received_date')->nullable();
            $table->decimal('usd_received', 18, 3)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pay_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('receive_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['currency_exchanges', 'supplier_payments', 'purchase_costs', 'purchase_invoice_lines', 'purchase_invoices', 'suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
