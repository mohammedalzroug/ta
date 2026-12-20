<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $t) {
            $t->unsignedSmallInteger('warranty_period')->nullable(); // فارغ = بدون ضمان
            $t->string('warranty_unit', 10)->default('month');      // day | month | year
        });
        Schema::table('sales_invoice_lines', function (Blueprint $t) {
            $t->date('warranty_until')->nullable();
        });
        Schema::create('warranties', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('sales_invoice_id')->constrained();
            $t->foreignId('sales_invoice_line_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone', 40)->nullable();
            $t->string('imei', 64)->nullable()->index();
            $t->unsignedInteger('qty')->default(1);
            $t->string('period_label', 40);
            $t->date('start_date');
            $t->date('end_date')->index();
            $t->string('status', 15)->default('active')->index(); // active | returned
            $t->foreignId('sales_return_id')->nullable()->constrained();
            $t->date('returned_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranties');
        Schema::table('sales_invoice_lines', fn (Blueprint $t) => $t->dropColumn('warranty_until'));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn(['warranty_period', 'warranty_unit']));
    }
};
