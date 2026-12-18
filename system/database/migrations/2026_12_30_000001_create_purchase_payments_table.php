<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** دفعات فاتورة المشتريات النقدية: نقداً من صندوق، أو بطاقة/تحويل من حساب مصرفي، ويمكن الجمع بينها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10); // cash | card | transfer
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 18, 3);
            $table->string('reference', 100)->nullable(); // رقم العملية / الحوالة
            $table->timestamps();
        });
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->string('method', 10)->default('cash')->after('pay_account_id');
            $table->string('reference', 100)->nullable()->after('method');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_payments', fn (Blueprint $t) => $t->dropColumn(['method', 'reference']));
        Schema::dropIfExists('purchase_payments');
    }
};
