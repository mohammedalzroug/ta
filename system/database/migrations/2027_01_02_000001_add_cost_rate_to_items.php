<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** سعر الدولار المرجّح الذي تمثله تكلفة رصيد الصنف (لإعادة تقييم التكلفة عند تغير الدولار) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', fn (Blueprint $t) => $t->decimal('cost_rate', 12, 4)->nullable());
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('cost_rate'));
    }
};
