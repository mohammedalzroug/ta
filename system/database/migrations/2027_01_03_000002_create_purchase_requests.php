<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طلبات الشراء (نواقص المحل): مستند تخطيط بدون أثر محاسبي، يتحول لاحقاً إلى فاتورة شراء */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->date('request_date');
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->string('status', 20)->default('draft'); // draft | sent | received | cancelled
            $t->string('notes', 500)->nullable();
            $t->decimal('total', 15, 3)->default(0);
            $t->foreignId('purchase_invoice_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('purchase_request_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->nullable()->constrained(); // فارغ = صنف جديد لم يُعرَّف بعد
            $t->string('name', 200);
            $t->unsignedInteger('qty');
            $t->decimal('unit_cost', 15, 3)->nullable(); // آخر سعر شراء أو السعر المتوقع
            $t->decimal('sale_price', 15, 3)->nullable();
            $t->decimal('line_total', 15, 3)->default(0);
            $t->integer('current_qty')->nullable(); // الرصيد وقت الطلب
            $t->string('note', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_lines');
        Schema::dropIfExists('purchase_requests');
    }
};
