<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Inventory\StockDocumentService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** وردية لم تُسلَّم من يوم سابق: تُسلَّم أولاً ثم تبدأ وردية اليوم */
class StaleShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private Warehouse $w1;

    private Item $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(now()->startOfMonth()->toDateString().' 10:00'));
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الرئيسي']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($admin);
        $this->case = Item::create(['code' => 'C1', 'name' => 'كفر', 'category_id' => ItemCategory::create(['name' => 'كفرات'])->id, 'sale_price' => 50]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 50, 'unit_cost' => '20']]]);
        $this->actingAs($this->cashier);
    }

    private function sell()
    {
        return $this->post(route('sales.store', 'pos'), ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => '50']]]);
    }

    public function test_after_midnight_continues_but_next_day_requires_handover(): void
    {
        $this->travelTo(now()->setTime(20, 0));
        $this->sell()->assertSessionHasNoErrors();
        $first = Shift::openFor($this->cashier);

        // بعد منتصف الليل (قبل 5 فجراً) نفس الوردية
        $this->travelTo(now()->addDay()->setTime(1, 30));
        $this->assertFalse($first->fresh()->isStale());
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame($first->id, Shift::openFor($this->cashier)->id);

        // صباح اليوم التالي: يجب التسليم أولاً
        $this->travelTo(now()->setTime(9, 0));
        $this->assertTrue($first->fresh()->isStale());
        $this->get(route('sales.create', 'pos'))->assertOk()->assertSee('سلّم ورديتك السابقة')->assertSee($first->number);
        $this->sell()->assertSessionHasErrors('shift');
        $this->assertSame(2, $first->invoices()->count());

        $this->post(route('shifts.submit', $first), ['declared_cash' => '100', 'back' => 'pos'])->assertRedirect(route('sales.create', 'pos'));
        $this->assertSame('submitted', $first->fresh()->status);
        $this->get(route('sales.create', 'pos'))->assertOk()->assertDontSee('سلّم ورديتك السابقة');
        $this->sell()->assertSessionHasNoErrors();
        $second = Shift::openFor($this->cashier);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(1, $second->invoices()->count());
    }

    public function test_manager_sees_stale_badge(): void
    {
        $this->sell();
        $shift = Shift::openFor($this->cashier);
        $this->travelTo(now()->addDays(2));
        $this->actingAs(User::where('username', 'boss')->first())->get(route('shifts.index'))->assertOk()->assertSee('مفتوحة منذ 2 يوم');
    }
}
