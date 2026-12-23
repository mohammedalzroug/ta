<?php

namespace App\Services\System;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FiscalYear;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use Database\Seeders\BaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تصفير البيانات لبدء العمل الرسمي.
 *  - transactions: حذف كل الحركات (قيود، فواتير، مخزون، رواتب، ورديات...) مع الإبقاء على
 *    البيانات الأساسية (الفروع، المستخدمين، دليل الحسابات، الأصناف، العملاء، الموردين، الموظفين، الإعدادات).
 *  - all: قاعدة بيانات جديدة تماماً (دليل الحسابات والأدوار فقط) + مدير وفرع أول.
 * قبل أي تصفير تُحفظ نسخة احتياطية من قاعدة البيانات (SQLite).
 */
class DataResetService
{
    /** جداول الحركات (تُحذف في وضع transactions). */
    public const TRANSACTION_TABLES = [
        'journal_lines', 'journal_entries',
        'stock_movements', 'stock_layers', 'stock_balances', 'stock_document_lines', 'stock_documents',
        'purchase_payments', 'purchase_costs', 'purchase_return_lines', 'purchase_returns', 'purchase_invoice_lines', 'purchase_invoices',
        'supplier_payments', 'currency_exchanges',
        'sales_payments', 'sales_invoice_services', 'sales_return_lines', 'sales_returns', 'sales_invoice_lines', 'sales_invoices',
        'customer_receipts', 'shift_commissions', 'shifts',
        'payroll_lines', 'payrolls', 'vouchers', 'attendances',
        'fx_revaluations', 'card_settlements', 'depreciation_runs', 'fixed_assets', 'bank_reconciliations',
        'delivery_orders', 'delivery_settlements', 'maintenance_job_logs', 'maintenance_jobs',
        'warranties', 'purchase_request_lines', 'purchase_requests',
        'offline_sync_failures', 'number_sequences', 'audit_logs', 'attachments',
        'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks',
    ];

    /** ملفات مرفقات المستندات المحذوفة (الصور في النسخ الاحتياطية تبقى كما هي) */
    private static function purgeAttachmentFiles(): void
    {
        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('attachments');
    }

    /** علامة «بدأ العمل الرسمي»: تمنع setup.bat و reset-demo.bat من مسح البيانات الحقيقية. */
    public static function markOfficial(): void
    {
        @file_put_contents(storage_path('app/official.lock'), 'official since '.now()->toDateTimeString().PHP_EOL);
    }

    /** نسخة احتياطية قبل التصفير؛ تعيد مسار الملف أو null إن لم تكن القاعدة SQLite. */
    public function backup(): ?string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return null;
        }
        $db = DB::connection()->getDatabaseName();
        if (! is_file($db)) {
            return null;
        }
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/before-reset-'.now()->format('Y-m-d_His').'.sqlite';
        for ($i = 2; is_file($path); $i++) {
            $path = $dir.'/before-reset-'.now()->format('Y-m-d_His')."-{$i}.sqlite";
        }
        copy($db, $path);

        return $path;
    }

    /** يحذف الحركات ويبقي البيانات الأساسية. يعيد عدد السجلات المحذوفة لكل جدول. */
    public function resetTransactions(?User $by = null): array
    {
        $counts = [];
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use (&$counts) {
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }
                foreach (self::TRANSACTION_TABLES as $t) {
                    if (Schema::hasTable($t)) {
                        $counts[$t] = DB::table($t)->delete();
                    }
                }
                DB::table('items')->update(['last_cost' => null] + (Schema::hasColumn('items', 'cost_rate') ? ['cost_rate' => null] : []));
                if (Schema::hasColumn('employees', 'advance_installment')) {
                    DB::table('employees')->update(['advance_installment' => 0, 'customer_installment' => 0]);
                }
                FiscalYear::query()->update(['status' => 'open']);
                Setting::put('locked_until', '');
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        self::purgeAttachmentFiles();
        self::markOfficial();
        AuditLog::record('system.reset', 'تصفير الحركات لبدء العمل الرسمي'.($by ? ' — '.$by->name : ''));

        return $counts;
    }

    /**
     * قاعدة بيانات جديدة: دليل الحسابات والأدوار والصلاحيات فقط، ثم مدير وفرع أول.
     * $keepSettings: إبقاء الإعدادات الحالية (اسم الشركة، الهاتف، الطابعات...).
     */
    public function resetAll(array $data, bool $keepSettings = true): User
    {
        $settings = $keepSettings && Schema::hasTable('settings') ? DB::table('settings')->get(['key', 'value'])->all() : [];

        // المستخدم الحالي سيُحذف: لا يُنسب إليه ما يسجّله الإعداد الأساسي
        $hadUser = auth()->hasUser();
        auth()->forgetUser();

        // حذف محتوى كل الجداول (البنية تبقى كما هي) ثم البيانات الأساسية من جديد
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () {
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }
                foreach (Schema::getTables() as $t) {
                    $name = $t['name'];
                    if (! in_array($name, ['migrations', 'sqlite_sequence'], true)) {
                        DB::table($name)->delete();
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        self::purgeAttachmentFiles();
        \Illuminate\Support\Facades\Cache::forget('settings.all');
        (new BaseSeeder)->setContainer(app())->__invoke();

        foreach ($settings as $s) {
            if ($s->key !== 'locked_until') {
                Setting::put($s->key, $s->value);
            }
        }
        if (! empty($data['company_name'])) {
            Setting::put('company_name', $data['company_name']);
        }
        self::markOfficial();

        return DB::transaction(function () use ($data, $hadUser) {
            $branch = Branch::create(['code' => 'B1', 'name' => $data['branch_name'] ?: 'الفرع الرئيسي']);
            app(AccountService::class)->ensureBranchAccounts($branch);
            Warehouse::ensureDefaultFor($branch);
            $admin = User::create([
                'name' => $data['admin_name'] ?: 'المدير',
                'username' => $data['username'],
                'password' => $data['password'],
                'role_id' => Role::where('key', 'admin')->value('id'),
                'branch_id' => null,
            ]);
            if ($hadUser) {
                auth()->setUser($admin);
            }
            AuditLog::record('system.reset', 'تصفير كامل للبيانات وبدء العمل الرسمي');

            return $admin;
        });
    }
}
