<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** البيع بالدولار في نقطة البيع: خزينة دولار لكل كاشير، وجرد الدولار عند إقفال الوردية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $t) {
            $t->foreignId('usd_account_id')->nullable()->after('cash_account_id')->constrained('accounts');
            $t->decimal('opening_usd', 18, 3)->nullable();
            $t->decimal('declared_usd', 18, 3)->nullable();
            $t->decimal('expected_usd', 18, 3)->nullable();
            $t->decimal('counted_usd', 18, 3)->nullable();
            $t->decimal('difference_usd', 18, 3)->nullable();
            $t->decimal('transferred_usd', 18, 3)->nullable();
            $t->decimal('difference_usd_base', 18, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('usd_account_id');
            $t->dropColumn(['opening_usd', 'declared_usd', 'expected_usd', 'counted_usd', 'difference_usd', 'transferred_usd', 'difference_usd_base']);
        });
    }
};
