<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // رقم تفويض البطاقة أو اسم المصرف المحوِّل (اختياري)
    public function up(): void
    {
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->string('reference', 60)->nullable()->after('account_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->dropColumn('reference');
        });
    }
};
