<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** نوع العمل في قسم الاستلام: صيانة أو سوفت وير */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_jobs', fn (Blueprint $t) => $t->string('job_type', 20)->default('maintenance')->index());
    }

    public function down(): void
    {
        Schema::table('maintenance_jobs', function (Blueprint $t) {
            $t->dropIndex(['job_type']);
            $t->dropColumn('job_type');
        });
    }
};
