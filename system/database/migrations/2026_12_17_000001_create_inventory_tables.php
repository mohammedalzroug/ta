<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('category_id')->constrained('item_categories')->restrictOnDelete();
            $table->string('barcode', 64)->nullable()->unique();
            $table->string('unit', 20)->default('قطعة');
            $table->decimal('sale_price', 18, 3)->default(0);
            $table->decimal('wholesale_price', 18, 3)->nullable();
            $table->unsignedInteger('min_qty')->default(0);
            $table->boolean('is_spare_part')->default(false);
            $table->boolean('track_imei')->default(false);
            $table->string('image')->nullable();
            $table->decimal('last_cost', 18, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->index('name');
        });

        // الرصيد الحالي لكل صنف في كل مستودع، بقيمتين: المتوسط و FIFO
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->integer('qty')->default(0);
            $table->decimal('avg_value', 18, 3)->default(0);
            $table->decimal('fifo_value', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'warehouse_id']);
        });

        Schema::create('stock_documents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('type', 20); // opening | adjustment | transfer
            $table->date('doc_date')->index();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->decimal('total_cost', 18, 3)->default(0);
            $table->decimal('surplus_cost', 18, 3)->default(0);
            $table->decimal('shortage_cost', 18, 3)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->integer('qty'); // الكمية المنقولة/الافتتاحية، أو الفرق في التسوية (+ فائض / - عجز)
            $table->integer('system_qty')->nullable(); // للتسوية: الرصيد في النظام
            $table->integer('counted_qty')->nullable(); // للتسوية: الكمية الفعلية
            $table->decimal('unit_cost', 18, 3)->default(0);
            $table->decimal('total_cost', 18, 3)->default(0);
            $table->string('imei')->nullable();
            $table->string('notes')->nullable();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('movement_date');
            $table->string('type', 30); // opening, adjustment_in, adjustment_out, transfer_in, transfer_out, purchase, sale...
            $table->integer('qty'); // موجب = وارد، سالب = صادر
            $table->decimal('cost_avg', 18, 3); // بإشارة الكمية
            $table->decimal('cost_fifo', 18, 3);
            $table->integer('qty_after');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['item_id', 'warehouse_id', 'id']);
            $table->index(['source_type', 'source_id']);
        });

        // طبقات FIFO: كل وارد طبقة، والصادر يستهلك الأقدم أولاً
        Schema::create('stock_layers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('movement_id')->constrained('stock_movements')->cascadeOnDelete();
            $table->date('layer_date');
            $table->integer('qty_in');
            $table->integer('qty_remaining');
            $table->decimal('remaining_value', 18, 3);
            $table->index(['item_id', 'warehouse_id', 'qty_remaining']);
        });
    }

    public function down(): void
    {
        foreach (['stock_layers', 'stock_movements', 'stock_document_lines', 'stock_documents', 'stock_balances', 'items', 'item_categories', 'warehouses'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
