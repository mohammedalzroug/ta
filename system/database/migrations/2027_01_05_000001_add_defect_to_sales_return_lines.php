<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الجهاز المعطوب في المرتجع: ينتظر قرار المحاسب (إتلاف، إرجاع للمورد، أو صالح للبيع) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_return_lines', function (Blueprint $t) {
            $t->boolean('defective')->default(false);
            $t->string('defect_status', 20)->nullable()->index(); // pending | damaged | supplier | restocked
            $t->string('defect_doc_type', 30)->nullable();
            $t->unsignedBigInteger('defect_doc_id')->nullable();
            $t->foreignId('defect_decided_by')->nullable()->constrained('users');
            $t->timestamp('defect_decided_at')->nullable();
            $t->string('defect_notes', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_return_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('defect_decided_by');
            $t->dropIndex(['defect_status']);
            $t->dropColumn(['defective', 'defect_status', 'defect_doc_type', 'defect_doc_id', 'defect_decided_at', 'defect_notes']);
        });
    }
};
