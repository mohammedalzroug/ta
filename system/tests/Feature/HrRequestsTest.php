<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Finance\PayrollService;
use App\Services\Finance\VoucherService;
use App\Services\Staff\AttendanceService;
use App\Services\Staff\EmployeeService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** أقساط السلف ودين المشتريات، قسيمة المرتب، الحضور والإضافي الاختياريان، وتصفح الكاشير للمبيعات */
class HrRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $w1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        app(JournalService::class)->post(['entry_date' => now()->startOfMonth()->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => 20000], ['account' => 'capital', 'credit' => 20000]]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bal(Account $a): string
    {
        return app(LedgerService::class)->balance($a);
    }

    private function day(int $d): string
    {
        return now()->startOfMonth()->addDays($d - 1)->toDateString();
    }

    public function test_advance_installment_from_voucher_and_customer_debt_installment(): void
    {
        $e = app(EmployeeService::class)->create(['name' => 'سالم', 'base_salary' => 1000, 'customer_installment' => 50]);
        $this->post('/vouchers/new/advance', ['voucher_date' => now()->toDateString(), 'money_account_id' => $this->cash()->id,
            'employee_id' => $e->id, 'amount' => '500', 'installment' => '100'])->assertSessionHasNoErrors();
        $this->assertSame('100.000', $e->fresh()->advance_installment);
        // دين مشتريات 120 على حساب العميل
        app(JournalService::class)->post(['entry_date' => now()->toDateString(), 'description' => 'دين', 'lines' => [
            ['account_id' => $e->customer->account_id, 'debit' => 120], ['account' => 'capital', 'credit' => 120]]]);

        $svc = app(PayrollService::class);
        $p = $svc->draft(now()->format('Y-m'), ['customer_pct' => 0], $this->admin);
        $l = $p->lines->first();
        $this->assertSame('100.000', $l->advance_deduction);
        $this->assertSame('50.000', $l->customer_deduction);
        $this->assertSame('850.000', $l->net);
        $svc->post($p, $this->admin);
        $this->assertSame('400.000', $this->bal($e->advanceAccount));
        $this->assertSame('70.000', $this->bal($e->customer->account));

        // القسط لا يزيد عن الرصيد المتبقي
        $e->update(['advance_installment' => 1000]);
        $p2 = $svc->draft(now()->addMonth()->format('Y-m'), [], $this->admin);
        $this->assertSame('400.000', $p2->lines->first()->advance_deduction);
    }

    public function test_payslip_prints_for_one_employee_or_all(): void
    {
        app(EmployeeService::class)->create(['name' => 'سالم', 'base_salary' => 1000]);
        app(EmployeeService::class)->create(['name' => 'علي', 'base_salary' => 800]);
        $p = app(PayrollService::class)->draft(now()->format('Y-m'), [], $this->admin);
        $this->get("/payroll/{$p->id}")->assertOk()->assertSee('قسائم المرتبات');
        $this->get("/payroll/{$p->id}/slips")->assertOk()->assertSee('قسيمة مرتب')->assertSee('سالم')->assertSee('علي')->assertSee('صافي المرتب');
        $line = $p->lines->firstWhere('employee.name', 'علي');
        $this->get("/payroll/{$p->id}/slips?line={$line->id}")->assertOk()->assertSee('علي')->assertDontSee('سالم');
    }

    public function test_attendance_is_optional_and_drives_absence_and_overtime(): void
    {
        $e = app(EmployeeService::class)->create(['name' => 'سالم', 'base_salary' => 3000, 'user_id' => $this->admin->id]);
        // غير مفعّل: لا كشف ولا تسجيل ذاتي
        $this->post('/attendance', ['date' => $this->day(1), 'rows' => [$e->id => ['status' => 'absent']]])->assertSessionHasErrors();
        $this->post('/attendance/punch', ['type' => 'in'])->assertSessionHasErrors();
        $this->get('/payroll')->assertOk();

        Setting::put('attendance_enabled', '1');
        Setting::put('overtime_enabled', '1');
        Setting::put('work_start', '09:00');
        Setting::put('work_end', '17:00');
        Setting::put('salary_days', '30');
        Setting::put('overtime_rate', '1.5');
        $this->post('/attendance', ['date' => $this->day(1), 'rows' => [$e->id => ['status' => 'absent']]])->assertSessionHasNoErrors();
        $this->post('/attendance', ['date' => $this->day(2), 'rows' => [$e->id => ['status' => 'absent']]]);
        $this->post('/attendance', ['date' => $this->day(3), 'rows' => [$e->id => ['status' => 'leave']]]);
        $this->post('/attendance', ['date' => $this->day(4), 'rows' => [$e->id => ['status' => 'present', 'check_in' => '08:00', 'check_out' => '19:00']]]);
        $this->post('/attendance', ['date' => $this->day(5), 'rows' => [$e->id => ['status' => 'present', 'check_in' => '09:20', 'check_out' => '17:00']]]);
        $a = Attendance::whereDate('date', $this->day(4))->first();
        $this->assertSame(180, $a->overtime_minutes);
        $this->assertSame(20, Attendance::whereDate('date', $this->day(5))->value('late_minutes'));
        $this->get('/attendance?date='.$this->day(4))->assertOk()->assertSee('سالم')->assertSee('3:00');

        $svc = app(PayrollService::class);
        $p = $svc->draft(now()->format('Y-m'), [], $this->admin);
        $l = $p->lines->first();
        // أجر اليوم 100، أجر الساعة 3000 ÷ (30 × 8) = 12.5 × 1.5 × 3 ساعات = 56.25
        $this->assertSame('2.00', $l->absence_days);
        $this->assertSame('200.000', $l->absence_deduction);
        $this->assertSame('3.00', $l->overtime_hours);
        $this->assertSame('56.250', $l->overtime_amount);
        $this->assertSame('2856.250', $l->net);
        $this->get("/payroll/{$p->id}")->assertSee('غياب (يوم)')->assertSee('إضافي (ساعة)');
        $this->get("/payroll/{$p->id}/slips")->assertSee('خصم غياب 2 يوم')->assertSee('إضافي 3 ساعة');

        // تعديل الأيام والساعات في الكشف
        $p = $svc->update($p, [$l->id => ['absence_days' => '1', 'overtime_hours' => '0']]);
        $this->assertSame('2900.000', $p->lines->first()->net);
        $svc->post($p, $this->admin);
        $this->assertSame('2900.000', $this->bal($e->payableAccount));

        // التسجيل الذاتي
        $this->post('/attendance/punch', ['type' => 'out'])->assertSessionHasErrors();
        $this->post('/attendance/punch', ['type' => 'in'])->assertSessionHasNoErrors();
        $this->post('/attendance/punch', ['type' => 'in'])->assertSessionHasErrors();
        $this->post('/attendance/punch', ['type' => 'out'])->assertSessionHasNoErrors();
        $this->assertNotNull(Attendance::where('employee_id', $e->id)->whereDate('date', now()->toDateString())->value('check_out'));
    }

    public function test_cashier_can_browse_branch_sales_read_only(): void
    {
        $cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->assertTrue($cashier->can('sales.browse'));
        $this->assertFalse($cashier->can('sales.view'));
        $this->actingAs($cashier)->get('/sales')->assertOk()->assertSee('فواتير المبيعات')->assertDontSee('فواتيري اليوم');
        $this->actingAs($cashier)->get('/sales?date='.now()->subDays(3)->toDateString())->assertOk();
    }
}
