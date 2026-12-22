<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Shift;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\IntegrityChecker;
use App\Services\Inventory\StockDocumentService;
use App\Services\Sales\SalesService;
use App\Services\Staff\ShiftService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** فاتورة نسيها الكاشير: المحاسب يضيفها على ورديته قبل الإقفال فتُطابق الوردية */
class ForgottenInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private User $cashier;

    private Warehouse $w1;

    private Warehouse $w2;

    private Item $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الرئيسي']);
        $b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        app(AccountService::class)->ensureBranchAccounts($b2);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->w2 = Warehouse::ensureDefaultFor($b2);
        $role = fn ($k) => Role::where('key', $k)->value('id');
        $this->accountant = User::create(['name' => 'المحاسب', 'username' => 'acc', 'password' => 'x', 'role_id' => $role('accountant')]);
        $this->cashier = User::create(['name' => 'سالم الكاشير', 'username' => 'c1', 'password' => 'x', 'role_id' => $role('cashier'), 'branch_id' => $b1->id]);
        $this->actingAs($this->accountant);
        $this->case = Item::create(['code' => 'C1', 'name' => 'كفر', 'category_id' => ItemCategory::create(['name' => 'كفرات'])->id, 'sale_price' => 50]);
        foreach ([$this->w1, $this->w2] as $w) {
            app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $w->id,
                'lines' => [['item_id' => $this->case->id, 'qty' => 20, 'unit_cost' => '20']]]);
        }
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->case->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => '100']]], $extra);
    }

    public function test_accountant_adds_forgotten_invoice_to_cashier_shift_and_it_reconciles(): void
    {
        app(SalesService::class)->post('pos', $this->payload(), $this->cashier);
        $shift = Shift::openFor($this->cashier);
        // الكاشير سلّم 200 (100 مسجلة + 100 فاتورة نسيها)
        app(ShiftService::class)->submit($shift, ['declared_cash' => '200'], $this->cashier);
        $this->assertSame(100000, app(ShiftService::class)->expectedCash($shift->fresh()));

        $this->get(route('shifts.show', $shift))->assertOk()->assertSee('فاتورة منسية على الوردية');
        $this->get(route('sales.create', ['kind' => 'pos', 'shift_id' => $shift->id]))->assertOk()->assertSee('فاتورة منسية')->assertSee('سالم الكاشير');
        $this->post(route('sales.store', 'pos'), $this->payload(['shift_id' => $shift->id]))->assertRedirect(route('shifts.show', $shift))->assertSessionHasNoErrors();

        $inv = SalesInvoice::latest('id')->first();
        $this->assertSame($shift->id, $inv->shift_id);
        $this->assertSame($this->cashier->id, $inv->seller_id);
        $this->assertSame($this->accountant->id, $inv->created_by);
        $this->assertSame($this->cashier->fresh()->cash_account_id, $inv->payments[0]->account_id);
        $this->assertNull(Shift::openFor($this->accountant)); // لم تُفتح وردية للمحاسب
        $this->assertSame(200000, app(ShiftService::class)->expectedCash($shift->fresh()));

        $closed = app(ShiftService::class)->close($shift->fresh(), ['counted_cash' => '200'], $this->accountant);
        $this->assertSame(0.0, (float) $closed->difference);
        $this->assertTrue(collect(app(IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));

        // بعد الإقفال لا يمكن الإضافة
        $this->post(route('sales.store', 'pos'), $this->payload(['shift_id' => $shift->id]))->assertSessionHasErrors();
    }

    public function test_guards_wrong_branch_and_cashier_cannot_use_it(): void
    {
        app(SalesService::class)->post('pos', $this->payload(), $this->cashier);
        $shift = Shift::openFor($this->cashier);
        $this->post(route('sales.store', 'pos'), $this->payload(['shift_id' => $shift->id, 'warehouse_id' => $this->w2->id]))->assertSessionHasErrors();
        $other = User::create(['name' => 'ك2', 'username' => 'c2', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($other)->get(route('sales.create', ['kind' => 'pos', 'shift_id' => $shift->id]))->assertForbidden();
        $this->post(route('sales.store', 'pos'), $this->payload(['shift_id' => $shift->id]))->assertSessionHasErrors();
        $this->assertSame(1, SalesInvoice::count());
    }
}
