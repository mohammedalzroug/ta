<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Finance\ClosingService;
use App\Services\Finance\PayrollService;
use App\Services\Finance\StatementService;
use App\Services\Finance\VoucherService;
use App\Services\Purchasing\CurrencyExchangeService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Sales\CustomerService;
use App\Services\Sales\SalesService;
use App\Services\Staff\EmployeeService;
use App\Services\Staff\ShiftService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $w1;

    private Item $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'إكسسوارات']);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 50]);
        app(JournalService::class)->post(['entry_date' => now()->startOfMonth()->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => 20000], ['account' => 'capital', 'credit' => 20000]]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bal($acc): string
    {
        return app(LedgerService::class)->balance($acc instanceof Account ? $acc : Account::bySystemKey($acc));
    }

    private function voucher(array $d)
    {
        return app(VoucherService::class)->post($d + ['voucher_date' => now()->toDateString(), 'money_account_id' => $this->cash()->id], $this->admin);
    }

    public function test_payment_receipt_transfer_and_advance_vouchers(): void
    {
        $v = $this->voucher(['type' => 'payment', 'counter_account_id' => Account::bySystemKey('exp_rent')->id, 'amount' => '1500', 'party' => 'المالك']);
        $this->assertSame('PV-'.now()->format('Y').'-00001', $v->number);
        $this->assertSame('1500.000', $this->bal('exp_rent'));
        $this->assertSame('18500.000', $this->bal($this->cash()));
        $this->voucher(['type' => 'receipt', 'counter_account_id' => Account::bySystemKey('owner_current')->id, 'amount' => '500']);
        $this->assertSame('19000.000', $this->bal($this->cash()));
        $bank = Account::where('code', '110301')->first();
        $this->voucher(['type' => 'transfer', 'counter_account_id' => $bank->id, 'amount' => '4000']);
        $this->assertSame('4000.000', $this->bal($bank));
        $e = app(EmployeeService::class)->create(['name' => 'سالم', 'base_salary' => 1000]);
        $this->voucher(['type' => 'advance', 'employee_id' => $e->id, 'amount' => '200']);
        $this->assertSame('200.000', $this->bal($e->advanceAccount));

        foreach ([
            ['type' => 'payment', 'counter_account_id' => Account::bySystemKey('exp_rent')->id, 'amount' => '999999'], // أكثر من الصندوق
            ['type' => 'payment', 'counter_account_id' => Account::bySystemKey('cogs')->id, 'amount' => '10'],       // لا يقبل اليدوي
            ['type' => 'payment', 'counter_account_id' => Account::bySystemKey('usd_safe')->id, 'amount' => '10'],   // حساب دولار
            ['type' => 'transfer', 'counter_account_id' => Account::bySystemKey('usd_safe')->id, 'amount' => '10'],  // عملة مختلفة
            ['type' => 'payment', 'counter_account_id' => Account::bySystemKey('expenses')->id, 'amount' => '10'],   // تجميعي
        ] as $bad) {
            try {
                $this->voucher($bad);
                $this->fail('accepted: '.json_encode($bad));
            } catch (AccountingException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_usd_payment_uses_safe_average_cost(): void
    {
        app(CurrencyExchangeService::class)->create(['exchange_date' => now()->toDateString(), 'pay_account_id' => $this->cash()->id,
            'safe_account_id' => Account::bySystemKey('usd_safe')->id, 'usd_amount' => '1000', 'rate' => '7.5', 'receive_now' => true], $this->admin);
        $v = $this->voucher(['type' => 'payment', 'money_account_id' => Account::bySystemKey('usd_safe')->id, 'counter_account_id' => Account::bySystemKey('exp_misc')->id, 'amount' => '100']);
        $this->assertSame('USD', $v->currency_code);
        $this->assertSame('750.000', $v->amount_base);
        $this->assertSame('750.000', $this->bal('exp_misc'));
    }

    public function test_payroll_draft_post_and_pay(): void
    {
        $tech = app(EmployeeService::class)->create(['name' => 'فني', 'base_salary' => 1000, 'is_technician' => true, 'technician_rate' => 50, 'user_id' => $this->admin->id]);
        $this->voucher(['type' => 'advance', 'employee_id' => $tech->id, 'amount' => '400']);
        // نصيب فني 50 من خدمة 100، وعجز وردية 30 على الموظف، ومشتريات بالآجل 50
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'customer_id' => $tech->customer_id,
            'services' => [['type' => 'maintenance', 'amount' => '100', 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => '50', 'account_id' => $this->cash()->id], ['method' => 'credit', 'amount' => '50']]], $this->admin);
        // نصيب صُرف نقداً عند البيع: لا يدخل في المرتب
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'services' => [['type' => 'installation', 'amount' => '40', 'employee_id' => $tech->id, 'pay_share' => true]],
            'payments' => [['method' => 'cash', 'amount' => '40', 'account_id' => $this->cash()->id]]], $this->admin);
        $shift = \App\Models\Shift::openFor($this->admin);
        $box = app(ShiftService::class)->expectedCash($shift);
        app(ShiftService::class)->close($shift, ['counted_cash' => Money::fromMinor($box - 30000)], $this->admin);

        $svc = app(PayrollService::class);
        $p = $svc->draft(now()->format('Y-m'), ['advance_pct' => 50, 'customer_pct' => 100], $this->admin);
        $l = $p->lines->first();
        $this->assertSame('200.000', $l->advance_deduction);
        $this->assertSame('30.000', $l->shortage_deduction);
        $this->assertSame('50.000', $l->customer_deduction);
        $this->assertSame('50.000', $l->technician_shares);
        $p = $svc->update($p, [$l->id => ['bonus' => '100', 'penalty' => '20']]);
        $l = $p->lines->first();
        // 1000 + 100 + 50 = 1150 − (200 + 30 + 50 + 20) = 850
        $this->assertSame('1150.000', $l->gross);
        $this->assertSame('850.000', $l->net);
        try {
            $svc->update($p, [$l->id => ['advance_deduction' => '500']]);
            $svc->post($p, $this->admin);
            $this->fail('over-deduction');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('أكبر من رصيده', $e->getMessage());
        }
        $p = $svc->update($p, [$l->id => ['advance_deduction' => '200']]);
        $p = $svc->post($p, $this->admin);
        $this->assertSame('posted', $p->status);
        $this->assertSame('1000.000', $this->bal('exp_salaries'));
        $this->assertSame('100.000', $this->bal('exp_bonuses'));
        $this->assertSame('20.000', $this->bal('rev_penalties'));
        $this->assertSame('200.000', $this->bal($tech->advanceAccount));
        $this->assertSame('0.000', $this->bal($tech->shortageAccount));
        $this->assertSame('0.000', $this->bal($tech->customer->account));
        $this->assertSame('850.000', $this->bal($tech->payableAccount));
        // الصرف بسند صرف مرتب، بحد المستحق
        try {
            $this->voucher(['type' => 'salary', 'employee_id' => $tech->id, 'amount' => '900']);
            $this->fail('over salary');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('المستحق', $e->getMessage());
        }
        $this->voucher(['type' => 'salary', 'employee_id' => $tech->id, 'amount' => '500']);
        $this->assertSame('350.000', $this->bal($tech->payableAccount));
        $this->voucher(['type' => 'salary', 'employee_id' => $tech->id, 'amount' => '350']);
        $this->assertSame('0.000', $this->bal($tech->payableAccount));
        $this->expectException(AccountingException::class);
        $svc->update($p->fresh(), [$l->id => ['bonus' => '1']]);
    }

    public function test_fx_revaluation_of_safe_customer_and_supplier(): void
    {
        $date = now()->toDateString();
        app(CurrencyExchangeService::class)->create(['exchange_date' => $date, 'pay_account_id' => $this->cash()->id,
            'safe_account_id' => Account::bySystemKey('usd_safe')->id, 'usd_amount' => '1000', 'rate' => '7', 'receive_now' => true], $this->admin);
        $c = app(CustomerService::class)->create(['name' => 'USD', 'phone' => '1', 'currency_code' => 'USD', 'opening_balance' => '200', 'opening_rate' => '7', 'opening_date' => $date]);
        $s = app(\App\Services\Purchasing\SupplierService::class)->create(['name' => 'S', 'phone' => '2', 'currency_code' => 'USD', 'opening_balance' => '500', 'opening_rate' => '7', 'opening_date' => $date]);
        $rev = app(ClosingService::class)->revalue($date, '7.5', $this->admin);
        // الخزنة +500، العميل +100 (ربح)، المورد 500×0.5 = 250 (خسارة) → صافي ربح 350
        $this->assertSame('7500.000', app(\App\Services\Purchasing\TreasuryService::class)->balance(Account::bySystemKey('usd_safe'))['base'] / 1000 .'.000');
        $this->assertSame('350.000', $this->bal('fx_differences'));
        $this->assertSame('600.000', $rev->gain);
        $this->assertSame('250.000', $rev->loss);
        $this->assertTrue(app(LedgerService::class)->trialBalance(now()->startOfYear()->toDateString(), $date)['balanced']);
        $this->expectException(AccountingException::class);
        app(ClosingService::class)->revalue($date, '7.5', $this->admin); // لا فروقات
    }

    public function test_statements_and_year_close(): void
    {
        $last = (int) now()->format('Y') - 1;
        $year = FiscalYear::create(['name' => (string) $last, 'start_date' => "{$last}-01-01", 'end_date' => "{$last}-12-31", 'status' => 'open', 'valuation_method' => 'average']);
        $j = app(JournalService::class);
        $j->post(['entry_date' => "{$last}-03-01", 'description' => 'رأس مال', 'lines' => [['account' => $this->cash(), 'debit' => 5000], ['account' => 'capital', 'credit' => 5000]]]);
        $j->post(['entry_date' => "{$last}-05-01", 'description' => 'إيراد', 'lines' => [['account' => $this->cash(), 'debit' => 1200], ['account' => 'rev_maintenance', 'credit' => 1200]]]);
        $j->post(['entry_date' => "{$last}-06-01", 'description' => 'إيجار', 'lines' => [['account' => 'exp_rent', 'debit' => 400], ['account' => $this->cash(), 'credit' => 400]]]);

        $is = app(StatementService::class)->income("{$last}-01-01", "{$last}-12-31");
        $this->assertSame(800000, $is['net']);
        $bs = app(StatementService::class)->balanceSheet("{$last}-12-31");
        $this->assertTrue($bs['balanced']);
        $this->assertSame(800000, $bs['profit']);

        Setting::put('locked_until', "{$last}-12-31");
        app(ClosingService::class)->closeYear($year, $this->admin);
        $this->assertSame('closed', $year->fresh()->status);
        $this->assertSame('800.000', $this->bal('current_year_pl'));
        $this->assertSame('0.000', $this->bal('rev_maintenance'));
        $bs = app(StatementService::class)->balanceSheet(now()->toDateString());
        $this->assertTrue($bs['balanced']);
        $this->assertSame(0, $bs['profit']);
        // قائمة دخل السنة المقفلة لا تتأثر بقيد الإقفال
        $this->assertSame(800000, app(StatementService::class)->income("{$last}-01-01", "{$last}-12-31")['net']);
        $this->expectException(AccountingException::class);
        $j->post(['entry_date' => "{$last}-07-01", 'description' => 'x', 'lines' => [['account' => 'exp_rent', 'debit' => 1], ['account' => 'capital', 'credit' => 1]]]);
    }

    public function test_cannot_close_current_year(): void
    {
        $this->expectException(AccountingException::class);
        app(ClosingService::class)->closeYear(FiscalYear::current(), $this->admin);
    }
}
