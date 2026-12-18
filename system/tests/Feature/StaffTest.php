<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\CommissionRule;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use App\Services\Staff\EmployeeService;
use App\Services\Staff\ShiftService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Warehouse $w1;

    private Item $phone;

    private Item $case;

    private ItemCategory $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]);
        $this->cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        $phones = ItemCategory::create(['name' => 'هواتف']);
        $this->acc = ItemCategory::create(['name' => 'إكسسوارات']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $phones->id, 'sale_price' => 1500]);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $this->acc->id, 'sale_price' => 50]);
        app(JournalService::class)->post(['entry_date' => now()->subDays(30)->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => 50000], ['account' => 'capital', 'credit' => 50000]]]);
        app(PurchaseService::class)->postLocal(['invoice_date' => now()->subDays(20)->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_price' => '1000'], ['item_id' => $this->case->id, 'qty' => 100, 'unit_price' => '10']]], $this->admin);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bal($acc): string
    {
        return app(LedgerService::class)->balance($acc instanceof Account ? $acc : Account::bySystemKey($acc));
    }

    private function employee(array $extra = []): Employee
    {
        return app(EmployeeService::class)->create($extra + ['name' => 'سالم', 'phone' => '0921111111', 'base_salary' => 1200, 'branch_id' => $this->w1->branch_id]);
    }

    private function sell(User $u, array $data)
    {
        return app(SalesService::class)->post('pos', $data + ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id], $u);
    }

    public function test_employee_gets_payable_advance_shortage_and_customer_accounts(): void
    {
        $e = $this->employee(['user_id' => $this->cashier->id]);
        $this->assertSame('E001', $e->code);
        $this->assertSame(Account::bySystemKey('salaries_payable')->id, $e->payableAccount->parent_id);
        $this->assertSame(Account::bySystemKey('employee_advances')->id, $e->advanceAccount->parent_id);
        $this->assertSame(Account::bySystemKey('employee_shortages')->id, $e->shortageAccount->parent_id);
        $this->assertSame('سالم (موظف)', $e->customer->name);
        $this->assertSame($e->id, Employee::forUser($this->cashier)->id);
        $this->expectException(AccountingException::class);
        $this->employee(['name' => 'آخر', 'user_id' => $this->cashier->id]);
    }

    public function test_service_line_books_revenue_and_technician_share(): void
    {
        $tech = $this->employee(['name' => 'فني', 'is_technician' => true, 'technician_rate' => 40]);
        // كفر 50 + تركيب شاشة 100 + برمجة 30 = 180، خصم 18 (10%)
        $inv = $this->sell($this->admin, ['discount' => '18', 'lines' => [['item_id' => $this->case->id, 'qty' => 1]],
            'services' => [['type' => 'installation', 'description' => 'تركيب شاشة', 'amount' => '100', 'employee_id' => $tech->id],
                ['type' => 'software', 'description' => 'تفليش', 'amount' => '30', 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => '162', 'account_id' => $this->cash()->id]]]);

        $this->assertSame('162.000', $inv->total);
        $this->assertSame('100.000', $this->bal('rev_installation'));
        $this->assertSame('30.000', $this->bal('rev_software'));
        $this->assertSame('50.000', $this->bal('sales_retail'));
        $svc = $inv->services->firstWhere('service_type', 'installation');
        $this->assertSame('90.000', $svc->net_total);
        $this->assertSame('36.000', $svc->share_amount); // 40% من الصافي بعد الخصم
        // البرمجة مثل الصيانة: 30 − 10% خصم = 27 × 40% = 10.800
        $this->assertSame('10.800', $inv->services->firstWhere('service_type', 'software')->share_amount);
        $this->assertSame('46.800', $this->bal('exp_technicians'));
        $this->assertSame('46.800', $this->bal($tech->payableAccount));
        $this->assertNotNull($inv->shift_id);
        $this->assertTrue(Shift::find($inv->shift_id)->isOpen());
        // خدمة فقط بدون أصناف
        $only = $this->sell($this->admin, ['services' => [['type' => 'maintenance', 'description' => 'سوكت شحن', 'amount' => '40', 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => '40', 'account_id' => $this->cash()->id]]]);
        $this->assertSame($inv->shift_id, $only->shift_id);
        $this->assertSame('40.000', $this->bal('rev_maintenance'));
        // الخدمة التي لها فني تتطلب اختياره
        $this->expectException(AccountingException::class);
        $this->sell($this->admin, ['services' => [['type' => 'installation', 'amount' => '20']], 'payments' => [['method' => 'cash', 'amount' => '20', 'account_id' => $this->cash()->id]]]);
    }

    /** تركيب شاشة: القطعة صنف من المخزون + أجرة التركيب خدمة. نصيب الفني من أجرة التركيب فقط، والزبون دفع بالبطاقة، والنصيب يُصرف نقداً من خزينة الكاشير */
    public function test_technician_share_on_installation_only_paid_cash_from_cashier_box(): void
    {
        $tech = $this->employee(['name' => 'فني الشاشات', 'is_technician' => true, 'technician_rate' => 50]);
        $box = app(\App\Services\Finance\CashBoxService::class)->boxFor($this->cashier);
        // بيعة نقدية أولى تضع 50 في خزينة الكاشير
        $this->sell($this->cashier, ['lines' => [['item_id' => $this->case->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => '50']]]);
        $this->assertSame('50.000', $this->bal($box));

        // القطعة 70 + التركيب 30 = 100 بالبطاقة
        $inv = $this->sell($this->cashier, ['lines' => [['item_id' => $this->case->id, 'qty' => 1, 'unit_price' => '50']],
            'services' => [['type' => 'installation', 'description' => 'تركيب شاشة', 'amount' => '30', 'employee_id' => $tech->id, 'pay_share' => '1']],
            'payments' => [['method' => 'card', 'amount' => '80']]]);
        $svc = $inv->services->first();
        $this->assertSame('15.000', $svc->share_amount); // 50% من 30 وليس من 80
        $this->assertTrue($svc->share_paid);
        $this->assertSame('35.000', $this->bal($box)); // خرج 15 نقداً
        $this->assertSame('0.000', $this->bal($tech->payableAccount)); // لا شيء مستحق له مع المرتب
        $this->assertSame('15.000', $this->bal('exp_technicians'));
        $shift = Shift::find($inv->shift_id);
        $this->assertSame(35000, app(ShiftService::class)->expectedCash($shift));

        // بدون الصرف النقدي: يبقى مستحقاً مع المرتب كما كان
        $inv2 = $this->sell($this->cashier, ['services' => [['type' => 'installation', 'amount' => '20', 'employee_id' => $tech->id]],
            'payments' => [['method' => 'card', 'amount' => '20']]]);
        $this->assertFalse($inv2->services->first()->share_paid);
        $this->assertSame('10.000', $this->bal($tech->payableAccount));
        $this->assertSame('35.000', $this->bal($box));

        // الخزينة لا تكفي لصرف النصيب
        $cashier2 = User::create(['name' => 'كاشير 2', 'username' => 'c2', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        try {
            $this->sell($cashier2, ['services' => [['type' => 'installation', 'amount' => '30', 'employee_id' => $tech->id, 'pay_share' => true]],
                'payments' => [['method' => 'card', 'amount' => '30']]]);
            $this->fail('expected box guard');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('بأكثر من رصيده', $e->getMessage());
        }
    }

    public function test_shift_close_with_commission_and_shortage_on_employee(): void
    {
        $e = $this->employee(['user_id' => $this->cashier->id]);
        CommissionRule::create(['name' => 'إكسسوارات', 'category_ids' => [$this->acc->id], 'daily_target' => 200, 'rate' => 10, 'basis' => 'all']);
        CommissionRule::create(['name' => 'زيادة', 'category_ids' => [$this->acc->id], 'daily_target' => 200, 'rate' => 5, 'basis' => 'excess']);
        CommissionRule::create(['name' => 'هواتف', 'category_ids' => [$this->phone->category_id], 'daily_target' => 5000, 'rate' => 1, 'basis' => 'all']);
        $this->actingAs($this->cashier);
        $inv = $this->sell($this->cashier, ['lines' => [['item_id' => $this->case->id, 'qty' => 6], ['item_id' => $this->phone->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => '1800', 'account_id' => $this->cash()->id]]]);
        // مرتجع كفر واحد في نفس الوردية: صافي الإكسسوارات 250
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id,
            'lines' => [['invoice_line_id' => $inv->lines->firstWhere('item_id', $this->case->id)->id, 'qty' => 1]]], $this->cashier);
        $shift = Shift::openFor($this->cashier);
        $expected = app(ShiftService::class)->expectedCash($shift);
        $this->assertSame(1750000, $expected);
        $summary = app(ShiftService::class)->summary($shift);
        $this->assertSame('1750.000', $summary['box_movement']);
        // النقد في خزينة الكاشير المستقلة، وليس في صندوق الفرع
        $this->assertSame('1750.000', $this->bal($this->cashier->fresh()->cashAccount));

        // الكاشير لا يقفل، يسلّم فقط
        try {
            app(ShiftService::class)->close($shift, ['counted_cash' => '0'], $this->cashier);
            $this->fail('cashier closed');
        } catch (AccountingException $ex) {
            $this->assertStringContainsString('للمحاسب', $ex->getMessage());
        }
        app(ShiftService::class)->submit($shift, ['declared_cash' => '1730'], $this->cashier);
        $this->assertNull(Shift::openFor($this->cashier));
        $shift = app(ShiftService::class)->close($shift->fresh(), ['counted_cash' => \App\Support\Money::fromMinor($expected - 20000)], $this->admin);
        $this->assertSame('closed', $shift->status);
        $this->assertSame('-20.000', $shift->difference);
        // 10% × 250 = 25 + 5% × 50 = 2.5، والهواتف لم تبلغ الهدف
        $this->assertSame('27.500', $shift->commission);
        $this->assertSame('27.500', $this->bal('exp_commissions'));
        $this->assertSame('27.500', $this->bal($e->payableAccount));
        $this->assertSame('20.000', $this->bal($e->shortageAccount));
        // النقد الفعلي رُحّل إلى خزينة الإيرادات وفرغت خزينة الكاشير
        $this->assertSame('1730.000', $shift->transferred);
        $this->assertSame('1730.000', $this->bal(Account::where('system_key', 'revenue_safe.branch.'.$this->w1->branch_id)->first()));
        $this->assertSame('0.000', $this->bal($this->cashier->fresh()->cashAccount));
        // إقفال مرة أخرى مرفوض
        $this->expectException(AccountingException::class);
        app(ShiftService::class)->close($shift, ['counted_cash' => 0], $this->admin);
    }

    public function test_overage_and_expense_shortage_needs_manager(): void
    {
        $this->sell($this->cashier, ['lines' => [['item_id' => $this->case->id, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => '100']]]);
        $shift = Shift::openFor($this->cashier);
        $box = app(ShiftService::class)->expectedCash($shift);
        $this->assertSame(100000, $box);
        try {
            app(ShiftService::class)->close($shift, ['counted_cash' => '0'], $this->admin);
            $this->fail('employee shortage without linked employee');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('غير مربوط', $e->getMessage());
        }
        $other = User::create(['name' => 'آخر', 'username' => 'c2', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id')]);
        try {
            app(ShiftService::class)->submit($shift, [], $other);
            $this->fail('other cashier');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('موظف آخر', $e->getMessage());
        }
        // المدير يقفل بزيادة 5
        $shift = app(ShiftService::class)->close($shift, ['counted_cash' => \App\Support\Money::fromMinor($box + 5000)], $this->admin);
        $this->assertSame('5.000', $shift->difference);
        $this->assertSame('5.000', $this->bal('rev_cash_over'));
    }

    public function test_http_screens_and_close_form(): void
    {
        $tech = $this->employee(['name' => 'فني', 'is_technician' => true, 'technician_rate' => 30]);
        $this->employee(['name' => 'كاشير', 'user_id' => $this->cashier->id]);
        foreach (['/employees', '/employees/create', '/employees/'.$tech->id, '/commission-rules', '/shifts', '/shift'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/employees', ['name' => 'جديد', 'base_salary' => '900', 'is_technician' => '1', 'technician_rate' => '25'])->assertRedirect();
        $this->post('/commission-rules', ['name' => 'ع', 'category_ids' => [$this->acc->id], 'daily_target' => '100', 'rate' => '5', 'basis' => 'all'])->assertRedirect();
        $this->assertSame(1, CommissionRule::count());

        $this->actingAs($this->cashier);
        $this->get('/sales/new/pos')->assertOk()->assertSee('svcModal', false)->assertSee('فني (30%)');
        $this->post('/sales/new/pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'services' => [['type' => 'maintenance', 'description' => 'صيانة', 'amount' => '60', 'employee_id' => $tech->id]],
            'payments' => [['method' => 'cash', 'amount' => '60', 'account_id' => $this->cash()->id]]])->assertRedirect('/sales/new/pos');
        $shift = Shift::openFor($this->cashier);
        $this->get('/shift')->assertRedirect('/shifts/'.$shift->id);
        $this->get('/shifts/'.$shift->id)->assertOk()->assertSee('تسليم الوردية')->assertDontSee('النقد المفروض في الخزينة');
        $this->get('/sales')->assertOk(); // تصفح فواتير الفرع للمراجعة
        $this->get('/employees')->assertForbidden();
        $box = app(ShiftService::class)->expectedCash($shift);
        $this->get('/shifts/'.$shift->id)->assertSee('تسليم الوردية');
        $this->post('/shifts/'.$shift->id.'/close', ['counted_cash' => \App\Support\Money::fromMinor($box)])->assertForbidden();
        $this->post('/shifts/'.$shift->id.'/submit', ['declared_cash' => '60'])->assertRedirect('/shifts/'.$shift->id);
        $this->assertSame('submitted', $shift->fresh()->status);
        $this->actingAs($this->admin);
        $this->get('/shifts?status=pending')->assertOk()->assertSee($shift->number);
        $this->get('/shifts/'.$shift->id)->assertOk()->assertSee('إقفال الوردية')->assertSee('تصحيح طريقة الدفع');
        $this->post('/shifts/'.$shift->id.'/close', ['counted_cash' => \App\Support\Money::fromMinor($box)])->assertRedirect('/shifts/'.$shift->id);
        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertSame('0.000', $shift->fresh()->difference);
        $this->get('/shifts/'.$shift->id)->assertOk()->assertSee('مطابق');
    }
}
