<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** دفع بالبطاقة على ماكينة فرع آخر: الفاتورة في فرعها، والقيمة تدخل حساب فرع الماكينة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->foreignId('machine_branch_id')->nullable()->constrained('branches');
        });
        Schema::table('card_settlements', function (Blueprint $t) {
            $t->boolean('per_branch')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('machine_branch_id'));
        Schema::table('card_settlements', fn (Blueprint $t) => $t->dropColumn('per_branch'));
    }
};
