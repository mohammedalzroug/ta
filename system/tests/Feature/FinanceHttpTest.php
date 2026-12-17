<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_http_screens(): void
    {
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);
        foreach (['/vouchers', '/vouchers/new/payment', '/vouchers/new/receipt', '/vouchers/new/transfer', '/vouchers/new/advance', '/payroll', '/closing',
            '/reports/income', '/reports/balance-sheet', '/reports/expenses', '/reports/payroll', '/reports/staff', '/reports/analytics', '/employees', '/shifts', '/'] as $url) {
            $this->get($url)->assertOk();
        }
        $p = \App\Models\Payroll::first();
        $this->get('/payroll/'.$p->id)->assertOk()->assertSee('ترحيل الكشف');
        $this->get('/vouchers/'.\App\Models\Voucher::first()->id)->assertOk();
        $this->get('/reports/balance-sheet')->assertDontSee('غير متوازنة');
        $this->post('/vouchers/new/payment', ['voucher_date' => now()->toDateString(), 'money_account_id' => Account::where('system_key', 'like', 'cash_lyd.branch.%')->value('id'),
            'counter_account_id' => Account::bySystemKey('exp_misc')->id, 'amount' => '12.5', 'notes' => 'قرطاسية'])->assertRedirect();
        $this->assertSame(1, \App\Models\Voucher::where('notes', 'قرطاسية')->count());

        $cashier = User::where('username', 'cashier1')->first();
        $this->actingAs($cashier);
        foreach (['/vouchers', '/vouchers/new/payment', '/payroll', '/closing', '/reports/income', '/reports/analytics'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
