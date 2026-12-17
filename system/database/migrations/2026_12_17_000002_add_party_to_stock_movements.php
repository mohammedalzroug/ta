<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** بيانات العرض في دفتر أستاذ الأصناف: رقم المستند، والطرف (مورد/عميل/مستودع)، وسعر البيع أو الشراء */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('document_number', 30)->nullable()->after('source_id');
            $table->string('party_type', 20)->nullable()->after('document_number'); // customer | supplier | warehouse
            $table->unsignedBigInteger('party_id')->nullable()->after('party_type');
            $table->string('party_name')->nullable()->after('party_id');
            $table->decimal('unit_price', 18, 3)->nullable()->after('party_name');
            $table->index(['party_type', 'party_id']);
            $table->index(['item_id', 'movement_date']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['party_type', 'party_id']);
            $table->dropIndex(['item_id', 'movement_date']);
            $table->dropColumn(['document_number', 'party_type', 'party_id', 'party_name', 'unit_price']);
        });
    }
};
