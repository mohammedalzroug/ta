<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\SalesService;
use App\Services\Staff\EmployeeService;
use App\Services\Staff\ShiftService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** البيع بالدولار من نقطة البيع: خزينة دولار لكل كاشير، وجرد الدولار وترحيله للخزنة الرئيسية عند إقفال الوردية */
class UsdPosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Warehouse $w1;

    private Item $phone;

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
        app(EmployeeService::class)->create(['name' => 'أحمد', 'base_salary' => 1000, 'user_id' => $this->cashier->id, 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => now()->toDateString(), 'rate' => 7.5, 'created_by' => $this->admin->id]);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1500]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '1000']]]);
    }

    private function bal(Account $a): array
    {
        return app(TreasuryService::class)->balance($a->fresh());
    }

    private function sellUsd(int $qty, array $extra = [])
    {
        return app(SalesService::class)->post('pos', $extra + ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'currency_code' => 'USD',
            'lines' => [['item_id' => $this->phone->id, 'qty' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 'AUTO']]], $this->cashier);
    }

    public function test_cashier_sells_in_usd_at_converted_price_into_own_usd_box(): void
    {
        // السعر 1500 د.ل ÷ 7.5 = 200$، والكاشير لا يملك تعديل السعر (يُطبّق السعر المحوّل رغم ما يُرسل)
        $inv = $this->sellUsd(2, ['lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'unit_price' => '1']]]);
        $this->assertSame('USD', $inv->currency_code);
        $this->assertSame('400.000', $inv->total);
        $this->assertSame('3000.000', $inv->total_base);
        $box = Account::where('system_key', 'cash_user_usd.'.$this->cashier->id)->first();
        $this->assertNotNull($box);
        $this->assertSame('USD', $box->currency_code);
        $this->assertSame(['fx' => 400000, 'base' => 3000000], $this->bal($box));
        $shift = \App\Models\Shift::openFor($this->cashier);
        $this->assertSame($box->id, $shift->usd_account_id);
        $this->assertSame(400000, app(ShiftService::class)->expectedUsd($shift));
        // الخدمات والبطاقة بالدينار فقط
        $this->expectException(AccountingException::class);
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'currency_code' => 'USD',
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'card', 'amount' => '200']]], $this->cashier);
    }

    public function test_usd_shortage_and_transfer_to_main_safe_at_close(): void
    {
        $svc = app(ShiftService::class);
        $this->sellUsd(1);
        $this->sellUsd(2);
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => '1500']]], $this->cashier);
        $shift = \App\Models\Shift::openFor($this->cashier);
        $svc->submit($shift, ['declared_cash' => '1500', 'declared_usd' => '600'], $this->cashier);
        $s = $svc->summary($shift->fresh());
        $this->assertSame('600.000', $s['expected_usd']);
        $this->assertSame(2, $s['usd_invoices']);
        $this->get("/shifts/{$shift->id}")->assertOk()->assertSee('الدولار المفروض')->assertSee('600.00 $');

        try {
            $svc->close($shift->fresh(), ['counted_cash' => '1500'], $this->admin);
            $this->fail('closed without counting USD');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('الدولار', $e->getMessage());
        }
        // وُجد 590$: عجز 10$ = 75 د.ل على الموظف، و590$ تذهب للخزنة الرئيسية
        $closed = $svc->close($shift->fresh(), ['counted_cash' => '1500', 'counted_usd' => '590'], $this->admin);
        $this->assertSame('-10.000', $closed->difference_usd);
        $this->assertSame('590.000', $closed->transferred_usd);
        $box = $closed->usdAccount;
        $this->assertSame(['fx' => 0, 'base' => 0], $this->bal($box));
        $this->assertSame(['fx' => 590000, 'base' => 4425000], $this->bal(Account::bySystemKey('usd_safe')));
        $emp = \App\Models\Employee::forUser($this->cashier);
        $this->assertSame(75000, $this->bal($emp->shortageAccount ?? Account::find($emp->shortage_account_id))['base']);
        $this->get("/shifts/{$shift->id}")->assertOk()->assertSee('590.00 $');
    }

    public function test_usd_overage_valued_at_day_rate_and_next_shift_starts_clean(): void
    {
        $svc = app(ShiftService::class);
        $this->sellUsd(1);
        $shift = \App\Models\Shift::openFor($this->cashier);
        $svc->submit($shift, [], $this->cashier);
        // بيع جديد قبل الإقفال: وردية جديدة لا تحسب دولار الوردية المسلّمة
        $this->sellUsd(1);
        $next = \App\Models\Shift::openFor($this->cashier);
        $this->assertNotSame($shift->id, $next->id);
        $this->assertSame(200000, $svc->expectedUsd($next));
        $closed = $svc->close($shift->fresh(), ['counted_cash' => '0', 'counted_usd' => '205'], $this->admin);
        $this->assertSame('5.000', $closed->difference_usd);
        $this->assertSame('37.500', app(\App\Services\Accounting\LedgerService::class)->balance(Account::bySystemKey('rev_cash_over')));
        // تبقى دولارات الوردية الجديدة فقط في خزينة الكاشير
        $this->assertSame(['fx' => 200000, 'base' => 1500000], $this->bal($closed->usdAccount));
        $this->assertSame(200000, $svc->expectedUsd($next->fresh()));
    }

    public function test_cashier_cannot_see_other_usd_boxes_and_permission_required(): void
    {
        $this->sellUsd(1);
        $other = User::create(['name' => 'سالم', 'username' => 'salem', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->cashier->branch_id]);
        $ids = app(TreasuryService::class)->moneyAccounts($other, 'USD')->pluck('system_key');
        $this->assertFalse($ids->contains('cash_user_usd.'.$this->cashier->id));
        $tech = User::create(['name' => 'فني', 'username' => 'tt', 'password' => 'x', 'role_id' => Role::where('key', 'technician')->value('id'), 'branch_id' => $this->cashier->branch_id]);
        $this->expectExceptionMessage('صلاحية البيع بالدولار');
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'currency_code' => 'USD',
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 'AUTO']]], $tech);
    }

    public function test_usd_cash_return_on_shift_comes_out_of_cashier_usd_box(): void
    {
        $svc = app(ShiftService::class);
        $inv = $this->sellUsd(2);
        $shift = \App\Models\Shift::openFor($this->cashier);
        $svc->submit($shift, [], $this->cashier);
        // المحاسب يرد هاتفاً نقداً بالدولار على الوردية المسلّمة
        $ret = app(\App\Services\Sales\SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'shift_id' => $shift->id, 'refund_type' => 'cash',
            'lines' => [['invoice_line_id' => $inv->lines->first()->id, 'qty' => 1]]], $this->admin);
        $this->assertSame('200.000', $ret->total);
        $this->assertSame(200000, $svc->expectedUsd($shift->fresh()));
        $this->assertSame(['fx' => 200000, 'base' => 1500000], $this->bal($shift->usdAccount));
        $svc->close($shift->fresh(), ['counted_cash' => '0', 'counted_usd' => '200'], $this->admin);
        $this->assertSame(['fx' => 0, 'base' => 0], $this->bal($shift->usdAccount));
        $this->assertSame(['fx' => 200000, 'base' => 1500000], $this->bal(Account::bySystemKey('usd_safe')));
        $this->assertSame(9, app(\App\Services\Inventory\InventoryService::class)->qtyOf($this->phone, $this->w1));
    }
}
