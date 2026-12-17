<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 7: باركودات متعددة، الطابعات، تسوية البطاقات، الأصول الثابتة والإهلاك،
 * مطابقة المصرف، تحديث الأسعار بسعر الصرف، البيع دون إنترنت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_barcodes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('barcode', 64)->unique();
            $t->timestamps();
        });

        Schema::table('items', function (Blueprint $t) {
            $t->decimal('price_rate', 12, 4)->nullable(); // سعر الدولار الذي بُني عليه سعر البيع
        });

        Schema::create('printers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('type', 12); // receipt80 | receipt58 | a4 | label
            $t->unsignedSmallInteger('label_width')->nullable();  // مم
            $t->unsignedSmallInteger('label_height')->nullable(); // مم
            $t->json('documents')->nullable(); // receipt | invoice | labels
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->boolean('is_active')->default(true);
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });

        Schema::table('sales_invoices', function (Blueprint $t) {
            $t->string('client_uuid', 40)->nullable()->unique(); // فواتير البيع دون إنترنت (منع التكرار عند المزامنة)
        });

        Schema::create('offline_sync_failures', function (Blueprint $t) {
            $t->id();
            $t->string('client_uuid', 40)->unique();
            $t->foreignId('user_id')->constrained();
            $t->json('payload');
            $t->string('error', 500);
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('card_settlements', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('settle_date')->index();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->decimal('card_sales', 18, 3)->default(0); // مبيعات البطاقة المسجلة في اليوم
            $t->decimal('gross', 18, 3);                  // الإجمالي المؤكد
            $t->decimal('rate', 6, 3);
            $t->decimal('fee', 18, 3);
            $t->decimal('net', 18, 3);
            $t->string('notes', 255)->nullable();
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('asset_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->decimal('rate', 6, 2); // نسبة الإهلاك السنوية %
            $t->foreignId('asset_account_id')->constrained('accounts');
            $t->foreignId('accum_account_id')->constrained('accounts');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->foreignId('asset_category_id')->constrained();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->date('acquired_at');
            $t->decimal('cost', 18, 3);
            $t->decimal('salvage', 18, 3)->default(0);
            $t->decimal('accumulated', 18, 3)->default(0);
            $t->date('depreciated_to')->nullable();
            $t->string('funding', 12); // cash | opening | existing
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->boolean('is_active')->default(true);
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('depreciation_runs', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('run_date');
            $t->decimal('total', 18, 3);
            $t->json('lines');
            $t->foreignId('journal_entry_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('bank_reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained();
            $t->date('statement_date');
            $t->decimal('statement_balance', 18, 3);
            $t->decimal('book_balance', 18, 3)->default(0);
            $t->decimal('cleared_balance', 18, 3)->default(0);
            $t->string('status', 10)->default('draft'); // draft | done
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::table('journal_lines', function (Blueprint $t) {
            $t->foreignId('bank_reconciliation_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('bank_reconciliation_id');
        });
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('depreciation_runs');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('asset_categories');
        Schema::dropIfExists('card_settlements');
        Schema::dropIfExists('offline_sync_failures');
        Schema::table('sales_invoices', function (Blueprint $t) {
            $t->dropUnique(['client_uuid']);
            $t->dropColumn('client_uuid');
        });
        Schema::dropIfExists('printers');
        Schema::table('items', function (Blueprint $t) {
            $t->dropColumn('price_rate');
        });
        Schema::dropIfExists('item_barcodes');
    }
};
