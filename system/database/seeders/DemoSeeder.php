<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/** بيانات وهمية للنسخة التجريبية فقط — لا تُستخدم على السيرفر الحقيقي */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = app(AccountService::class);
        $main = Branch::updateOrCreate(['code' => 'B1'], ['name' => 'الفرع الرئيسي', 'address' => 'طرابلس — شارع عمر المختار', 'phone' => '0910000001']);
        $second = Branch::updateOrCreate(['code' => 'B2'], ['name' => 'الفرع الثاني', 'address' => 'طرابلس — قرجي', 'phone' => '0920000002']);
        $accounts->ensureBranchAccounts($main);
        $accounts->ensureBranchAccounts($second);

        $role = fn ($key) => Role::where('key', $key)->value('id');
        $admin = User::updateOrCreate(['username' => 'admin'], ['name' => 'المدير', 'password' => 'admin123', 'role_id' => $role('admin'), 'branch_id' => null]);
        User::updateOrCreate(['username' => 'accountant'], ['name' => 'المحاسب', 'password' => '123456', 'role_id' => $role('accountant'), 'branch_id' => null]);
        User::updateOrCreate(['username' => 'cashier1'], ['name' => 'كاشير الفرع الرئيسي', 'password' => '123456', 'role_id' => $role('cashier'), 'branch_id' => $main->id]);
        User::updateOrCreate(['username' => 'cashier2'], ['name' => 'كاشير الفرع الثاني', 'password' => '123456', 'role_id' => $role('cashier'), 'branch_id' => $second->id]);

        // أسعار صرف وهمية لآخر 30 يوماً
        for ($i = 30; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $rate = round(7.20 + sin($i / 4) * 0.15 + (30 - $i) * 0.004, 2);
            ExchangeRate::updateOrCreate(['currency_code' => 'USD', 'rate_date' => $date], ['rate' => $rate, 'created_by' => $admin->id]);
        }

        if (\App\Models\JournalEntry::exists()) {
            return;
        }
        Auth::login($admin);
        $journal = app(JournalService::class);
        $d = fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString();
        $rate = fn (int $daysAgo) => ExchangeRate::rateFor('USD', $d($daysAgo));

        $journal->post([
            'entry_date' => $d(28), 'description' => 'إيداع رأس المال (بيانات تجريبية)', 'branch_id' => $main->id,
            'lines' => [
                ['account' => "cash_lyd.branch.{$main->id}", 'debit' => 30000],
                ['account' => "cash_lyd.branch.{$second->id}", 'debit' => 15000, 'branch_id' => $second->id],
                ['account' => 'usd_safe', 'fx_debit' => 5000, 'fx_rate' => $rate(28)],
                ['account' => '110301', 'debit' => 20000],
                ['account' => 'capital', 'credit' => 65000 + round(5000 * $rate(28), 3)],
            ],
        ]);
        $journal->post([
            'entry_date' => $d(20), 'description' => 'دفع دينار للصراف لشراء 2000 دولار', 'branch_id' => $main->id,
            'lines' => [
                ['account' => 'fx_purchase_clearing', 'debit' => round(2000 * $rate(20), 3)],
                ['account' => "cash_lyd.branch.{$main->id}", 'credit' => round(2000 * $rate(20), 3)],
            ],
        ]);
        $journal->post([
            'entry_date' => $d(19), 'description' => 'استلام 2000 دولار من الصراف', 'branch_id' => $main->id,
            'lines' => [
                ['account' => 'usd_safe', 'fx_debit' => 2000, 'fx_rate' => $rate(20)],
                ['account' => 'fx_purchase_clearing', 'credit' => round(2000 * $rate(20), 3)],
            ],
        ]);
        foreach ([[$main, 15, 'exp_rent', 2500, 'إيجار شهر الفرع الرئيسي'], [$second, 15, 'exp_rent', 1800, 'إيجار شهر الفرع الثاني'],
            [$main, 10, 'exp_utilities', 320.5, 'فاتورة كهرباء'], [$second, 7, 'exp_telecom', 150, 'اشتراك إنترنت'],
            [$main, 3, 'exp_misc', 75.25, 'أدوات نظافة وضيافة']] as [$branch, $ago, $exp, $amount, $desc]) {
            $journal->post([
                'entry_date' => $d($ago), 'description' => $desc, 'branch_id' => $branch->id,
                'lines' => [
                    ['account' => $exp, 'debit' => $amount],
                    ['account' => "cash_lyd.branch.{$branch->id}", 'credit' => $amount],
                ],
            ]);
        }
        $journal->post([
            'entry_date' => $d(5), 'description' => 'تحويل نقدية من الفرع الرئيسي للفرع الثاني', 'branch_id' => $main->id,
            'lines' => [
                ['account' => "cash_lyd.branch.{$second->id}", 'debit' => 3000],
                ['account' => "cash_lyd.branch.{$main->id}", 'credit' => 3000],
            ],
        ]);
        Auth::logout();
    }
}
