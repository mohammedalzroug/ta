<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** نصيب الفني صُرف نقداً من خزينة الكاشير لحظة البيع (بدل إضافته لمستحقاته مع المرتب) */
    public function up(): void
    {
        Schema::table('sales_invoice_services', function (Blueprint $table) {
            $table->boolean('share_paid')->default(false)->after('share_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoice_services', function (Blueprint $table) {
            $table->dropColumn('share_paid');
        });
    }
};
