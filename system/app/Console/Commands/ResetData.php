<?php

namespace App\Console\Commands;

use App\Services\System\DataResetService;
use Illuminate\Console\Command;

/** تصفير البيانات لبدء العمل الرسمي من سطر الأوامر (مفيد على الاستضافة). */
class ResetData extends Command
{
    protected $signature = 'raseen:reset
        {mode=all : all = تصفير كامل، transactions = حذف الحركات فقط}
        {--company= : اسم الشركة}
        {--branch=الفرع الرئيسي : اسم الفرع الأول}
        {--username=admin : اسم مستخدم المدير}
        {--password= : كلمة مرور المدير (6 أحرف على الأقل)}
        {--force : دون سؤال التأكيد}';

    protected $description = 'تصفير البيانات لبدء العمل الرسمي (مع نسخة احتياطية لقاعدة SQLite)';

    public function handle(DataResetService $service): int
    {
        $mode = $this->argument('mode');
        if (! in_array($mode, ['all', 'transactions'], true)) {
            $this->error('mode must be all or transactions');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('This will DELETE data permanently. Continue?')) {
            return self::SUCCESS;
        }
        $backup = $service->backup();
        if ($backup) {
            $this->info('Backup: '.$backup);
        }
        if ($mode === 'transactions') {
            $service->resetTransactions();
            if ($this->option('company')) {
                \App\Models\Setting::put('company_name', $this->option('company'));
            }
            $this->info('Transactions deleted. Master data kept.');

            return self::SUCCESS;
        }
        $password = $this->option('password') ?: $this->secret('Admin password (min 6)');
        if (strlen((string) $password) < 6) {
            $this->error('Password must be at least 6 characters.');

            return self::FAILURE;
        }
        $admin = $service->resetAll([
            'company_name' => $this->option('company'), 'branch_name' => $this->option('branch'),
            'admin_name' => 'المدير', 'username' => $this->option('username'), 'password' => $password,
        ], false);
        $this->info('Done. Login: '.$admin->username);

        return self::SUCCESS;
    }
}
