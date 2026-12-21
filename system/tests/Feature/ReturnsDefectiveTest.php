<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\SalesReturnLine;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\IntegrityChecker;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierService;
use App\Services\Sales\DefectiveService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use App\Services\Staff\ShiftService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المرتجع: صلاحية موظف المبيعات، اختيار خزينة الرد، والجهاز المعطوب وقرار المحاسب */
class ReturnsDefectiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $accountant;

    private User $cashier1;

    private User $cashier2;

    private Warehouse $w1;

    private Item $phone;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $role = fn ($k) => Role::where('key', $k)->value('id');
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => $role('admin'), 'branch_id' => $b1->id]);
        $this->accountant = User::create(['name' => 'محاسب', 'username' => 'acc', 'password' => 'x', 'role_id' => $role('accountant'), 'branch_id' => $b1->id]);
        $this->cashier1 = User::create(['name' => 'كاشير 1', 'username' => 'c1', 'password' => 'x', 'role_id' => $role('cashier'), 'branch_id' => $b1->id]);
        $this->cashier2 = User::create(['name' => 'كاشير 2', 'username' => 'c2', 'password' => 'x', 'role_id' => $role('cashier'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        app(JournalService::class)->post(['entry_date' => now()->startOfMonth()->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->safe(), 'debit' => 50000], ['account' => 'capital', 'credit' => 50000]]]);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'سامسونج A15', 'category_id' => $cat->id, 'sale_price' => 1000, 'track_imei' => true,
            'warranty_period' => 6, 'warranty_unit' => 'month']);
        $this->supplier = app(SupplierService::class)->create(['name' => 'مورد الهواتف', 'phone' => '0912222222', 'currency_code' => 'LYD']);
        app(PurchaseService::class)->postLocal(['invoice_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit',
            'supplier_id' => $this->supplier->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 3, 'unit_price' => '800', 'imei' => '351000000000001, 351000000000002, 351000000000003']]], $this->admin);
    }

    private function safe(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function sellAs(User $u, string $imei)
    {
        $this->actingAs($u);

        return app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'customer_name' => 'زبون',
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1, 'imei' => $imei]], 'payments' => [['method' => 'cash', 'amount' => '1000']]], $u);
    }

    private function qty(): int
    {
        return (int) StockBalance::where('item_id', $this->phone->id)->where('warehouse_id', $this->w1->id)->value('qty');
    }

    public function test_cashier_returns_are_off_by_default_and_setting_allows_them_from_own_till(): void
    {
        $inv = $this->sellAs($this->cashier1, '351000000000001');
        $this->sellAs($this->cashier2, '351000000000002');
        $this->actingAs($this->cashier2)->get(route('sales-returns.create'))->assertForbidden();

        Setting::put('cashier_returns', '1');
        $this->get(route('sales-returns.create'))->assertOk()->assertSee('من خزينتك')->assertDontSee('name="refund_account_id"', false);
        // الكاشير 2 يرجع فاتورة الكاشير 1: يخرج من خزينة الكاشير 2 ضمن ورديته حتى لو أرسل حساباً آخر
        $this->post(route('sales-returns.store'), ['return_date' => now()->toDateString(), 'sales_invoice_id' => $inv->id, 'warehouse_id' => $this->w1->id,
            'refund_type' => 'cash', 'refund_account_id' => $this->safe()->id,
            'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1, 'imei' => '351000000000001', 'defective' => '1']]])->assertRedirect();
        $ret = \App\Models\SalesReturn::latest('id')->first();
        $box2 = $this->cashier2->fresh()->cash_account_id;
        $this->assertSame($box2, $ret->refund_account_id);
        $this->assertSame(Shift::openFor($this->cashier2)->id, $ret->shift_id);
        $this->assertSame(0, app(ShiftService::class)->expectedCash(Shift::openFor($this->cashier2)));
        $this->assertSame('pending', $ret->lines[0]->defect_status);
    }

    public function test_accountant_chooses_till_and_return_joins_that_cashier_open_shift(): void
    {
        $inv = $this->sellAs($this->cashier1, '351000000000002');
        $shift1 = Shift::openFor($this->cashier1);
        $this->assertSame(1000000, app(ShiftService::class)->expectedCash($shift1));

        $this->actingAs($this->accountant)->get(route('sales-returns.create'))->assertOk()->assertSee('وردية كاشير 1 لم تُقفل');
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash',
            'refund_account_id' => $this->cashier1->fresh()->cash_account_id, 'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1]]], $this->accountant);
        $this->assertSame(0, app(ShiftService::class)->expectedCash($shift1->fresh()));
        $this->assertSame($shift1->id, \App\Models\SalesReturn::latest('id')->value('shift_id'));

        // أو من خزينة الإيرادات (لا وردية)
        $inv2 = $this->sellAs($this->cashier1, '351000000000003');
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv2->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash',
            'refund_account_id' => $this->safe()->id, 'lines' => [['invoice_line_id' => $inv2->lines[0]->id, 'qty' => 1]]], $this->accountant);
        $this->assertSame(1000000, app(ShiftService::class)->expectedCash($shift1->fresh()));
        $this->assertNull(\App\Models\SalesReturn::latest('id')->value('shift_id'));
        app(ShiftService::class)->close($shift1->fresh(), ['counted_cash' => '1000'], $this->accountant);
        $this->assertTrue(collect(app(IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));
    }

    public function test_defective_device_waits_for_accountant_decision(): void
    {
        $returnOf = function (string $imei) {
            $inv = $this->sellAs($this->admin, $imei);

            return app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash',
                'refund_account_id' => $this->safe()->id, 'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1, 'imei' => $imei, 'defective' => true]]], $this->admin)->lines[0];
        };
        $a = $returnOf('351000000000001');
        $b = $returnOf('351000000000002');
        $c = $returnOf('351000000000003');
        $this->assertSame(3, $this->qty()); // دخلت المخزون عادياً ولا إتلاف تلقائي
        $this->assertSame(0, StockDocument::where('type', 'damage')->count());
        $this->get(route('defective.index'))->assertOk()->assertSee('351000000000001')->assertSee('مورد الهواتف');
        $this->actingAs($this->cashier1)->get(route('defective.index'))->assertForbidden();
        $this->actingAs($this->accountant);

        // إتلاف
        $this->post(route('defective.decide', $a), ['decision' => 'damage', 'notes' => 'شاشة محروقة'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('damaged', $a->fresh()->defect_status);
        $this->assertSame(2, $this->qty());
        $this->assertSame('800.000', number_format(app(LedgerService::class)->balance(Account::bySystemKey('exp_inventory_damage')), 3, '.', ''));

        // إرجاع للمورد على فاتورة الشراء الأصلية (بالـ IMEI): يُخصم من حسابه 800
        $before = app(LedgerService::class)->balance($this->supplier->account);
        app(DefectiveService::class)->toSupplier($b->fresh(), $this->accountant);
        $this->assertSame('supplier', $b->fresh()->defect_status);
        $pr = PurchaseReturn::find($b->fresh()->defect_doc_id);
        $this->assertNotNull($pr->purchase_invoice_id);
        $this->assertEqualsWithDelta($before - 800, app(LedgerService::class)->balance($this->supplier->account), 0.001);
        $this->assertSame(1, $this->qty());

        // صالح للبيع: يبقى في المخزون
        $this->post(route('defective.decide', $c), ['decision' => 'restock'])->assertRedirect();
        $this->assertSame('restocked', $c->fresh()->defect_status);
        $this->assertSame(1, $this->qty());

        // لا قرار مرتين
        $this->post(route('defective.decide', $a), ['decision' => 'restock'])->assertSessionHasErrors();
        $this->get(route('defective.index', ['status' => 'all']))->assertOk()->assertSee('أُتلف')->assertSee('أُرجع للمورد');
        $this->assertTrue(collect(app(IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));
    }
}
