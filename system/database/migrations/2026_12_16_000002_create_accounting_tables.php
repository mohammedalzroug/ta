<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('type', 10); // asset | liability | equity | revenue | expense
            $table->boolean('is_group')->default(false);
            $table->unsignedTinyInteger('level')->default(1);
            // NULL = الدينار الليبي (العملة الأساسية)
            $table->string('currency_code', 3)->nullable();
            $table->foreign('currency_code')->references('code')->on('currencies');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('system_key', 80)->nullable()->unique();
            $table->boolean('is_system')->default(false);
            $table->boolean('allow_manual')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('entry_date')->index();
            $table->foreignId('fiscal_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 500);
            $table->string('reference', 100)->nullable();
            // مصدر القيد: يدوي أو فاتورة بيع/شراء... (للمراحل القادمة)
            $table->string('source_type', 50)->default('manual');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 10)->default('posted'); // posted | reversed
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->decimal('total', 18, 3)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('entry_date');
            // المبالغ بالدينار الليبي (العملة الأساسية)
            $table->decimal('debit', 18, 3)->default(0);
            $table->decimal('credit', 18, 3)->default(0);
            // المبالغ بالعملة الأجنبية لحسابات الدولار
            $table->string('currency_code', 3)->nullable();
            $table->decimal('fx_rate', 14, 4)->nullable();
            $table->decimal('fx_debit', 18, 3)->default(0);
            $table->decimal('fx_credit', 18, 3)->default(0);
            $table->string('memo')->nullable();
            $table->index(['account_id', 'entry_date']);
            $table->index(['branch_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
