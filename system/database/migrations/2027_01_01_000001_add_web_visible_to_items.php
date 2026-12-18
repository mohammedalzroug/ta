<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الربط مع الموقع الإلكتروني: إخفاء صنف معيّن من الموقع */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', fn (Blueprint $t) => $t->boolean('web_visible')->default(true));
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('web_visible'));
    }
};
