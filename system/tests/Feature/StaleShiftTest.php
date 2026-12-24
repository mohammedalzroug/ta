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

    public function test_late_night_shift_continues_but_after_idle_gap_requires_handover(): void
    {
        $this->travelTo(now()->setTime(20, 0));
        $this->sell()->assertSessionHasNoErrors();
        $first = Shift::openFor($this->cashier);

        // الدوام يمتد حتى الثانية بعد منتصف الليل: نفس الوردية
        $this->travelTo(now()->addHours(3)); // 23:00
        $this->sell()->assertSessionHasNoErrors();
        $this->travelTo(now()->addHours(3)); // 02:00
        $this->assertFalse($first->fresh()->isStale());
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame($first->id, Shift::openFor($this->cashier)->id);
        $this->get(route('sales.create', 'pos'))->assertOk()->assertDontSee('سلّم ورديتك السابقة');

        // أُغلق الجهاز دون تسليم، وفُتح الساعة 10 صباحاً: يجب التسليم أولاً
        $this->travelTo(now()->addHours(8));
        $this->assertTrue($first->fresh()->isStale());
        // المحاسب يضيف صباحاً فاتورة منسية على نفس الوردية: تبقى متوقفة ويُطلب التسليم
        \App\Models\SalesInvoice::where('shift_id', $first->id)->latest('id')->first()->replicate(['number', 'client_uuid'])
            ->fill(['number' => 'X-FORGOT', 'created_by' => \App\Models\User::where('id', '!=', $this->cashier->id)->value('id'), 'created_at' => now()])->saveQuietly();
        $this->assertTrue($first->fresh()->isStale());
        \App\Models\SalesInvoice::where('number', 'X-FORGOT')->delete();
        $this->get(route('sales.create', 'pos'))->assertOk()->assertSee('سلّم ورديتك السابقة')->assertSee($first->number);
        $this->sell()->assertSessionHasErrors('shift');
        $this->assertSame(3, $first->invoices()->count());

        $this->post(route('shifts.submit', $first), ['declared_cash' => '150', 'back' => 'pos'])->assertRedirect(route('sales.create', 'pos'));
        $this->assertSame('submitted', $first->fresh()->status);
        $this->get(route('sales.create', 'pos'))->assertOk()->assertDontSee('سلّم ورديتك السابقة');
        $this->sell()->assertSessionHasNoErrors();
        $second = Shift::openFor($this->cashier);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(1, $second->invoices()->count());
    }

    public function test_idle_hours_setting_and_manager_badge_and_logout_reminder(): void
    {
        $this->sell();
        $shift = Shift::openFor($this->cashier);
        $this->get(route('sales.create', 'pos'))->assertSee('لم تُسلَّم بعد'); // تذكير عند تسجيل الخروج
        \App\Models\Setting::put('shift_idle_hours', '3');
        $this->travelTo(now()->addHours(2));
        $this->assertFalse($shift->fresh()->isStale());
        $this->travelTo(now()->addHours(2));
        $this->assertTrue($shift->fresh()->isStale());
        $this->actingAs(User::where('username', 'boss')->first())->get(route('shifts.index'))->assertOk()->assertSee('متوقفة منذ 4 ساعة');
    }
}
