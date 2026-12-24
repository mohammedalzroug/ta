<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\DeliveryOrder;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalEntry;
use App\Models\MaintenanceJob;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Accounting\OpeningEntryImportService;
use App\Services\Finance\CashBoxService;
use App\Services\Finance\VoucherService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Sales\DeliveryService;
use App\Services\Sales\MaintenanceService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use App\Services\Staff\EmployeeService;
use App\Services\Staff\ShiftService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class Phase8Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $cashier2;

    private Warehouse $w1;

    private Item $phone;

    private Item $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $role = fn ($k) => Role::where('key', $k)->value('id');
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => $role('admin'), 'branch_id' => $b1->id]);
        $this->cashier = User::create(['name' => 'أحمد', 'username' => 'ahmed', 'password' => 'x', 'role_id' => $role('cashier'), 'branch_id' => $b1->id]);
        $this->cashier2 = User::create(['name' => 'سالم', 'username' => 'salem', 'password' => 'x', 'role_id' => $role('cashier'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1000]);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 50, 'barcode' => '222']);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '700'], ['item_id' => $this->case->id, 'qty' => 50, 'unit_cost' => '10']]]);
    }

    private function bal($acc): string
    {
        return app(LedgerService::class)->balance($acc instanceof Account ? $acc : Account::bySystemKey($acc));
    }

    private function safe(): Account
    {
        return Account::where('system_key', 'revenue_safe.branch.'.$this->w1->branch_id)->first();
    }

    private function sell(User $u, array $lines, array $payments, array $extra = [])
    {
        return app(SalesService::class)->post('pos', $extra + ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => $lines, 'payments' => $payments], $u);
    }

    public function test_each_cashier_has_own_box_and_revenue_safe_collects_shifts(): void
    {
        $this->assertNotNull($this->safe(), 'خزينة الإيرادات تُنشأ مع الفرع');
        // حتى لو أرسل الكاشير صندوق الفرع، النقد يدخل خزينته
        $branchBox = Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
        $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 2]], [['method' => 'cash', 'amount' => '100', 'account_id' => $branchBox->id]]);
        $this->sell($this->cashier2, [['item_id' => $this->phone->id, 'qty' => 1]], [['method' => 'cash', 'amount' => '600'], ['method' => 'card', 'amount' => '400']]);
        $box1 = $this->cashier->fresh()->cashAccount;
        $box2 = $this->cashier2->fresh()->cashAccount;
        $this->assertNotSame($box1->id, $box2->id);
        $this->assertSame('خزينة أحمد', $box1->name);
        $this->assertSame('100.000', $this->bal($box1));
        $this->assertSame('600.000', $this->bal($box2));
        $this->assertSame('0.000', $this->bal($branchBox));
        $this->assertSame('400.000', $this->bal('card_clearing'));

        // الكاشير لا يرى خزينة زميله
        $ids = app(\App\Services\Purchasing\TreasuryService::class)->moneyAccounts($this->cashier)->pluck('id');
        $this->assertFalse($ids->contains($box2->id));
        $this->assertTrue(app(\App\Services\Purchasing\TreasuryService::class)->moneyAccounts($this->admin)->pluck('id')->contains($box2->id));

        $svc = app(ShiftService::class);
        foreach ([$this->cashier, $this->cashier2] as $u) {
            $s = Shift::openFor($u);
            $svc->submit($s, [], $u);
            $svc->close($s->fresh(), ['counted_cash' => Money::fromMinor($svc->expectedCash($s)), 'shortage_to' => 'expense'], $this->admin);
        }
        $this->assertSame('700.000', $this->bal($this->safe()));
        $this->assertSame('0.000', $this->bal($box1));
        $this->assertSame('0.000', $this->bal($box2));
    }

    public function test_link_box_from_chart_and_reject_shared_box(): void
    {
        $acc = app(AccountService::class)->create(['parent_id' => Account::bySystemKey('cash_lyd')->id, 'name' => 'درج الكاشير 1']);
        app(CashBoxService::class)->link($this->cashier, $acc->id);
        $this->assertSame($acc->id, $this->cashier->fresh()->cash_account_id);
        $this->expectException(AccountingException::class);
        app(CashBoxService::class)->link($this->cashier2, $acc->id);
    }

    public function test_accountant_adjusts_shift_then_closes_with_shortage_and_float(): void
    {
        $emp = app(EmployeeService::class)->create(['name' => 'أحمد', 'base_salary' => 1000, 'user_id' => $this->cashier->id]);
        $inv = $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 4]], [['method' => 'cash', 'amount' => '200']]);
        $this->sell($this->cashier, [['item_id' => $this->phone->id, 'qty' => 1]], [['method' => 'cash', 'amount' => '1000']]);
        $svc = app(ShiftService::class);
        $shift = Shift::openFor($this->cashier);
        $svc->submit($shift, ['declared_cash' => '800'], $this->cashier);
        $shift->refresh();
        $this->assertSame('submitted', $shift->status);

        // بيع جديد بعد التسليم يفتح وردية جديدة ولا يختلط بالسابقة
        $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 1]], [['method' => 'cash', 'amount' => '50']]);
        $next = Shift::openFor($this->cashier);
        $this->assertNotSame($shift->id, $next->id);
        $this->assertSame(1200000, $svc->expectedCash($shift));
        $this->assertSame(50000, $svc->expectedCash($next));

        // المحاسب: الهاتف دُفع بالبطاقة لا نقداً، ومرتجع كفر واحد، ومصروف ضيافة من الخزينة
        $svc->correctMethod($shift, ['from' => 'cash', 'to' => 'card', 'amount' => '1000', 'note' => 'خطأ الكاشير'], $this->admin);
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'refund_type' => 'cash', 'shift_id' => $shift->id,
            'lines' => [['invoice_line_id' => $inv->lines->first()->id, 'qty' => 1]]], $this->admin);
        app(VoucherService::class)->post(['type' => 'payment', 'shift_id' => $shift->id, 'counter_account_id' => Account::bySystemKey('exp_misc')->id,
            'amount' => '20', 'notes' => 'ضيافة'], $this->admin);
        // 1200 - 1000 - 50 - 20 = 130
        $this->assertSame(130000, $svc->expectedCash($shift->fresh()));
        $this->assertSame(50000, $svc->expectedCash($next), 'تعديلات الوردية السابقة لا تمس الحالية');
        $this->assertSame('1000.000', $this->bal('card_clearing'));
        $summary = $svc->summary($shift->fresh());
        $this->assertCount(2, $summary['adjustments']);
        // شاشة الوردية المسلّمة تعرض المبلغ بعد التعديلات لا ما حُفظ عند التسليم
        $this->actingAs($this->admin)->get("/shifts/{$shift->id}")->assertOk()->assertSee('130.000');

        // الكاشير لا يصحح ولا يقفل
        try {
            $svc->correctMethod($shift, ['from' => 'cash', 'to' => 'card', 'amount' => '1'], $this->cashier);
            $this->fail('cashier adjusted');
        } catch (AccountingException) {
        }

        // وجد 120: عجز 10 على الموظف، ويترك 20 فكة في خزينة الكاشير
        $closed = $svc->close($shift->fresh(), ['counted_cash' => '120', 'float_left' => '20'], $this->admin);
        $this->assertSame('-10.000', $closed->difference);
        $this->assertSame('100.000', $closed->transferred);
        $this->assertSame('10.000', $this->bal($emp->shortageAccount));
        $this->assertSame('100.000', $this->bal($this->safe()));
        // الفكة تُضاف لرصيد بداية الوردية الحالية: خزينته = 20 فكة + 50 بيع جديد
        $this->assertSame(70000, $svc->expectedCash($next->fresh()));
        $this->assertSame('70.000', $this->bal($this->cashier->fresh()->cashAccount));
        $this->expectException(AccountingException::class);
        $svc->correctMethod($closed, ['from' => 'cash', 'to' => 'card', 'amount' => '1'], $this->admin);
    }

    public function test_delivery_sale_settlement_and_return(): void
    {
        $svc = app(DeliveryService::class);
        $co = $svc->saveCompany(['name' => 'السريع', 'default_fee' => '15']);
        $this->assertSame('delivery_companies', $co->account->parent->system_key);
        $d = fn ($extra = []) => ['delivery' => ['company_id' => $co->id, 'recipient_name' => 'منى', 'recipient_phone' => '0910000000', 'address' => 'طرابلس'] + $extra];
        $inv1 = $this->sell($this->cashier, [['item_id' => $this->phone->id, 'qty' => 1]], [['method' => 'delivery', 'amount' => '1000']], $d());
        $inv2 = $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 2]], [['method' => 'delivery', 'amount' => '100']], $d(['fee' => '10']));
        $inv3 = $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 1]], [['method' => 'delivery', 'amount' => '50']], $d());
        $this->assertSame('1150.000', $this->bal($co->account));
        $this->assertSame(7, (int) \App\Models\StockBalance::where('item_id', $this->case->id)->value('qty') - 40);
        $o1 = $inv1->delivery;
        $this->assertSame('pending', $o1->status);
        $this->assertSame('15.000', $o1->fee);
        $this->assertSame('10.000', $inv2->delivery->fee);

        // التوصيل مع دفع آخر مرفوض
        try {
            $this->sell($this->cashier, [['item_id' => $this->case->id, 'qty' => 1]], [['method' => 'delivery', 'amount' => '25'], ['method' => 'cash', 'amount' => '25']], $d());
            $this->fail('split delivery');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('الوحيدة', $e->getMessage());
        }

        $svc->markDelivered($o1, $this->admin);
        $s = $svc->settle($co, ['account_id' => $this->safe()->id, 'orders' => [$o1->id => ['selected' => 1, 'fee' => '15'], $inv2->delivery->id => ['selected' => 1, 'fee' => '10']]], $this->admin);
        $this->assertSame('1100.000', $s->gross);
        $this->assertSame('1075.000', $s->net);
        $this->assertSame('1075.000', $this->bal($this->safe()));
        $this->assertSame('25.000', $this->bal('exp_delivery'));
        $this->assertSame('50.000', $this->bal($co->account));
        $this->assertSame('settled', $o1->fresh()->status);

        // الثالثة رجعت: مرتجع كامل لصالح الشركة وعودة البضاعة
        $svc->returnOrder($inv3->delivery, [], $this->admin);
        $this->assertSame('returned', $inv3->delivery->fresh()->status);
        $this->assertSame('0.000', $this->bal($co->account));
        $this->assertSame(48, (int) \App\Models\StockBalance::where('item_id', $this->case->id)->value('qty'));
        $this->expectException(AccountingException::class);
        $svc->settle($co, ['account_id' => $this->safe()->id, 'orders' => [$inv3->delivery->id => ['selected' => 1]]], $this->admin);
    }

    public function test_maintenance_receive_work_and_deliver_with_invoice(): void
    {
        $tech = app(EmployeeService::class)->create(['name' => 'فني', 'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 40]);
        $svc = app(MaintenanceService::class);
        try {
            $svc->receive(['customer_name' => 'زبون', 'device' => 'A55', 'problem' => 'شاشة'], $this->cashier);
            $this->fail('no phone');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('هاتف', $e->getMessage());
        }
        $job = $svc->receive(['customer_name' => 'زبون', 'customer_phone' => '0920000000', 'device' => 'سامسونج A55', 'problem' => 'الشاشة مكسورة',
            'estimate' => '150', 'technician_id' => $tech->id], $this->cashier);
        $this->assertStringStartsWith('MJ-', $job->number);
        $svc->update($job, ['status' => 'in_progress', 'diagnosis' => 'تبديل شاشة'], $this->admin);
        $svc->update($job, ['status' => 'ready', 'note' => 'جاهز'], $this->admin);
        $this->assertNotNull($job->fresh()->ready_at);
        $job = $svc->deliver($job->fresh(), ['amount' => '100', 'parts' => [['code' => '222', 'qty' => 1]], 'payment_method' => 'cash'], $this->cashier);
        $this->assertSame('delivered', $job->status);
        $inv = $job->invoice;
        $this->assertSame('150.000', $inv->total);
        $this->assertSame('40.000', $inv->services->first()->share_amount);
        $this->assertSame('150.000', $this->bal($this->cashier->fresh()->cashAccount));
        $this->assertSame('100.000', $this->bal('rev_maintenance'));
        $this->assertCount(4, $job->logs);
        $this->expectException(AccountingException::class);
        $svc->update($job, ['status' => 'in_progress'], $this->admin);
    }

    public function test_software_job_in_same_section_with_filter_and_software_revenue(): void
    {
        $tech = app(EmployeeService::class)->create(['name' => 'فني برمجة', 'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 50]);
        $svc = app(MaintenanceService::class);
        $sw = $svc->receive(['job_type' => 'software', 'customer_name' => 'زبون', 'customer_phone' => '0920000000', 'device' => 'A15', 'problem' => 'تفليش',
            'technician_id' => $tech->id], $this->cashier);
        $mt = $svc->receive(['customer_name' => 'زبون', 'customer_phone' => '0920000001', 'device' => 'A55', 'problem' => 'شاشة'], $this->cashier);
        $this->assertSame('software', $sw->job_type);
        $this->assertSame('maintenance', $mt->job_type);
        $this->actingAs($this->admin);
        $this->get(route('maintenance.index', ['type' => 'software']))->assertOk()->assertSee($sw->number)->assertDontSee($mt->number);
        $this->get(route('maintenance.index', ['type' => 'maintenance']))->assertOk()->assertSee($mt->number)->assertDontSee($sw->number);
        $this->get(route('maintenance.index'))->assertOk()->assertSee($sw->number)->assertSee($mt->number);
        $this->get(route('maintenance.create', ['type' => 'software']))->assertOk()->assertSee('سوفت وير');
        $this->post(route('maintenance.store'), ['job_type' => 'software', 'customer_name' => 'ز', 'customer_phone' => '0911', 'device' => 'iPhone', 'problem' => 'نقل بيانات'])
            ->assertRedirect();
        $this->assertSame('software', \App\Models\MaintenanceJob::latest('id')->value('job_type'));
        // التسليم: الإيراد في إيرادات السوفت وير ونسبة الفني 50%
        $job = $svc->deliver($sw->fresh(), ['amount' => '40', 'payment_method' => 'cash'], $this->cashier);
        $line = $job->invoice->services->first();
        $this->assertSame('software', $line->service_type);
        $this->assertSame('20.000', $line->share_amount);
        $this->assertSame('40.000', $this->bal('rev_software'));
        $this->get(route('maintenance.show', $job))->assertOk()->assertSee('جهاز سوفت وير');
        $this->get(route('maintenance.receipt', $job))->assertOk()->assertSee('سوفت وير');
    }

    public function test_unassigned_job_goes_to_the_technician_who_works_on_it(): void
    {
        $techUser = \App\Models\User::create(['name' => 'فني', 'username' => 'tt', 'password' => 'x123456', 'role_id' => \App\Models\Role::where('key', 'technician')->value('id'), 'branch_id' => $this->cashier->branch_id]);
        $tech = app(EmployeeService::class)->create(['name' => 'فني', 'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 40, 'user_id' => $techUser->id]);
        $other = app(EmployeeService::class)->create(['name' => 'فني آخر', 'base_salary' => 900, 'is_technician' => true, 'technician_rate' => 30]);
        $svc = app(MaintenanceService::class);
        $job = $svc->receive(['customer_name' => 'زبون', 'customer_phone' => '0920000000', 'device' => 'A55', 'problem' => 'شحن'], $this->cashier);
        $svc->update($job, ['status' => 'ready'], $techUser);
        $this->assertSame($tech->id, $job->fresh()->technician_id);
        // جهاز بلا فني: يُحدَّد الفني عند التسليم
        $job2 = $svc->receive(['customer_name' => 'زبون', 'customer_phone' => '0920000000', 'device' => 'A15', 'problem' => 'شاشة'], $this->cashier);
        $job2 = $svc->deliver($job2, ['amount' => '50', 'payment_method' => 'cash', 'technician_id' => $other->id], $this->cashier);
        $this->assertSame('15.000', $job2->invoice->services->first()->share_amount);
    }

    public function test_opening_entry_creates_new_customers_and_suppliers(): void
    {
        $svc = app(OpeningEntryImportService::class);
        $csv = tempnam(sys_get_temp_dir(), 'op').'.csv';
        $h = 'رقم الحساب,اسم الحساب,مدين (د.ل),دائن (د.ل),المبلغ بالدولار,ملاحظة,نوع الطرف (عميل/مورد),الهاتف';
        file_put_contents($csv, implode("\n", [$h,
            ',محل النور,2400,,,,عميل,0915550000',
            ',شركة الأفق للاستيراد,,7500,1000,,مورد,00971500000',
            ',مورد محلي,,900,,,مورد,0921110000',
            ',عميل بلا هاتف,100,,,,عميل,',
        ]));
        $p = $svc->parse($csv, 'csv', '7.5');
        $this->assertSame(1, $p['errors']);
        $this->assertStringContainsString('هاتف', implode(' ', $p['rows'][3]['errors']));
        file_put_contents($csv, implode("\n", array_slice(explode("\n", file_get_contents($csv)), 0, 4)));
        $p = $svc->parse($csv, 'csv', '7.5');
        $this->assertSame(0, $p['errors']);
        $svc->import($p, now()->startOfYear()->toDateString(), 'x.csv');
        $c = \App\Models\Customer::where('name', 'محل النور')->first();
        $this->assertSame('2400.000', $this->bal($c->account));
        $f = \App\Models\Supplier::where('name', 'شركة الأفق للاستيراد')->first();
        $this->assertSame('USD', $f->currency_code);
        $this->assertSame(['fx' => 1000000, 'base' => 7500000], app(\App\Services\Purchasing\TreasuryService::class)->balance($f->account));
        $this->assertSame('900.000', $this->bal(\App\Models\Supplier::where('name', 'مورد محلي')->first()->account));
        // إعادة نفس الملف: الأطراف موجودة الآن فتُطابق بالاسم ولا تُنشأ مرة أخرى
        $p = $svc->parse($csv, 'csv', '7.5');
        $this->assertNull($p['rows'][0]['create']);
        $this->assertSame($c->account_id, $p['rows'][0]['account_id']);
    }

    public function test_opening_entry_from_excel(): void
    {
        $customer = app(\App\Services\Sales\CustomerService::class)->create(['name' => 'عميل قديم', 'phone' => '0911111111']);
        $svc = app(OpeningEntryImportService::class);
        $path = tempnam(sys_get_temp_dir(), 'op').'.xlsx';
        $svc->template($path);
        $this->assertGreaterThan(1000, filesize($path));

        $csv = tempnam(sys_get_temp_dir(), 'op').'.csv';
        $bank = Account::where('code', '110301')->first();
        file_put_contents($csv, implode("\n", [
            'رقم الحساب,اسم الحساب,مدين (د.ل),دائن (د.ل),المبلغ بالدولار,ملاحظة',
            "{$bank->code},,25000,,,",
            ',عميل قديم,1500,,,',
            'usd_safe_code,,,,1000,',
            '3101,,,30000,,رأس المال',
            '99999,,10,,,',
        ]));
        $usdSafe = Account::bySystemKey('usd_safe');
        file_put_contents($csv, str_replace('usd_safe_code', $usdSafe->code, file_get_contents($csv)));
        $p = $svc->parse($csv, 'csv', '7.5');
        $this->assertSame(1, $p['errors']);
        // الحساب الخاطئ يمنع الترحيل
        try {
            $svc->import($p, now()->startOfYear()->toDateString(), 'x.csv');
            $this->fail('imported with errors');
        } catch (AccountingException) {
        }
        file_put_contents($csv, implode("\n", array_slice(explode("\n", file_get_contents($csv)), 0, 5)));
        $p = $svc->parse($csv, 'csv', '7.5');
        $this->assertSame(0, $p['errors']);
        $this->assertSame('34000.000', $p['debit']);
        $entry = $svc->import($p, now()->startOfYear()->toDateString(), 'x.csv');
        $this->assertSame('opening', $entry->source_type);
        $this->assertSame('25000.000', $this->bal($bank));
        $this->assertSame('1500.000', $this->bal($customer->account));
        $this->assertSame('7500.000', $this->bal($usdSafe));
        $this->assertSame(1000000, app(\App\Services\Purchasing\TreasuryService::class)->balance($usdSafe)['fx']);
        // رأس المال: 30000 من الملف + الفرق 4000 + المخزون الافتتاحي 7500 — مباشرة دون قيد تسوية
        $this->assertSame('41500.000', $this->bal('capital'));
        $this->assertSame('0.000', $this->bal('opening_balances'));
        $lines = $entry->lines()->where('account_id', Account::bySystemKey('capital')->id)->pluck('memo')->all();
        $this->assertContains('فرق الأرصدة الافتتاحية', $lines);
    }

    public function test_year_close_goes_to_profit_and_loss_account(): void
    {
        $pl = Account::bySystemKey('current_year_pl');
        $this->assertSame('الأرباح والخسائر', $pl->name);
        $this->assertTrue((bool) $pl->allow_manual, 'المحاسب يوزع الربح منه بقيد يومية');
        $this->assertTrue(Account::bySystemKey('partners_current')->is_group);
    }

    public function test_screens(): void
    {
        $co = app(DeliveryService::class)->saveCompany(['name' => 'السريع', 'default_fee' => '15']);
        $inv = $this->sell($this->admin, [['item_id' => $this->case->id, 'qty' => 1]], [['method' => 'delivery', 'amount' => '50']], ['delivery' => ['company_id' => $co->id]]);
        $job = app(MaintenanceService::class)->receive(['customer_name' => 'ز', 'customer_phone' => '1', 'device' => 'ج', 'problem' => 'ع'], $this->admin);
        foreach (['/delivery', '/delivery-companies', '/delivery-collect', '/maintenance', '/maintenance/create', "/maintenance/{$job->id}",
            "/maintenance/{$job->id}/receipt", '/opening-import', '/users/'.$this->cashier->id.'/edit', '/sales/new/pos', '/shifts?status=pending'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/opening-import/template')->assertOk();
        $this->get('/sales/new/pos')->assertSee('بيانات التوصيل');
        $this->post('/delivery/'.$inv->delivery->id.'/delivered')->assertRedirect();
        $this->assertSame('delivered', $inv->delivery->fresh()->status);

        // إنشاء خزينة للمستخدم من شاشة المستخدمين
        $this->put('/users/'.$this->cashier2->id, ['name' => 'سالم', 'username' => 'salem', 'role_id' => $this->cashier2->role_id, 'branch_id' => $this->w1->branch_id,
            'is_active' => '1', 'cash_box' => 'new'])->assertRedirect('/users');
        $this->assertSame('خزينة سالم', $this->cashier2->fresh()->cashAccount->name);

        // استلام جهاز عبر الشاشة
        $this->post('/maintenance', ['customer_name' => 'علي', 'customer_phone' => '0912', 'device' => 'آيفون', 'problem' => 'بطارية'])->assertRedirect();
        $this->assertSame(2, MaintenanceJob::count());

        // رفع القيد الافتتاحي ومراجعته
        $file = UploadedFile::fake()->createWithContent('op.csv', "رقم الحساب,اسم الحساب,مدين,دائن\n110301,,100,\n3101,,,100\n");
        $this->post('/opening-import/preview', ['file' => $file, 'entry_date' => now()->toDateString()])->assertOk()->assertSee('ترحيل القيد الافتتاحي');

        // الكاشير: لا تحصيل ولا قيد افتتاحي
        $this->actingAs($this->cashier);
        $this->get('/delivery')->assertOk();
        $this->get('/delivery-collect')->assertForbidden();
        $this->get('/opening-import')->assertForbidden();
        $this->get('/maintenance/create')->assertOk();
    }
}
