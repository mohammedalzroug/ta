<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الدفع المختلط: دولار نقداً داخل فاتورة بالدينار (المبلغ بالدولار وسعر الصرف المستخدم) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->decimal('fx_amount', 18, 3)->nullable()->after('amount_base');
            $t->decimal('fx_rate', 18, 4)->nullable()->after('fx_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->dropColumn(['fx_amount', 'fx_rate']);
        });
    }
};
