<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** صور ومستندات مرفقة بفواتير المشتريات والسندات والقيود (تُحفظ خارج المجلد العام) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->string('attachable_type', 100);
            $t->unsignedBigInteger('attachable_id');
            $t->string('path');
            $t->string('original_name')->nullable();
            $t->string('mime', 60);
            $t->unsignedInteger('size');
            $t->foreignId('uploaded_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
