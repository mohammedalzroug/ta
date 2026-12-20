<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Purchasing\ShortageService;
use App\Services\Sales\SalesService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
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
            ['account' => $this->cash(), 'debit' => 50000], ['account' => 'capital', 'credit' => 50000]]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    public function test_shortages_by_sales_velocity_and_request_to_purchase_invoice(): void
    {
        $cat = ItemCategory::create(['name' => 'شواحن']);
        $fast = Item::create(['code' => 'C1', 'name' => 'شاحن سريع', 'category_id' => $cat->id, 'sale_price' => 45, 'last_cost' => 22]);
        $slow = Item::create(['code' => 'C2', 'name' => 'كابل نادر', 'category_id' => $cat->id, 'sale_price' => 20]);
        $minq = Item::create(['code' => 'C3', 'name' => 'سماعة', 'category_id' => $cat->id, 'sale_price' => 30, 'min_qty' => 10]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->subDays(40)->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [
            ['item_id' => $fast->id, 'qty' => 40, 'unit_cost' => '22'], ['item_id' => $slow->id, 'qty' => 50, 'unit_cost' => '5'], ['item_id' => $minq->id, 'qty' => 6, 'unit_cost' => '12']]]);
        // بيع 30 شاحن خلال الشهر (يوم = 1) ← يبقى 10 = 10 أيام فقط
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $fast->id, 'qty' => 30], ['item_id' => $slow->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => '1370', 'account_id' => $this->cash()->id]]], $this->admin);

        $rows = app(ShortageService::class)->list(null, 30, 30);
        $f = $rows->firstWhere('item.id', $fast->id);
        $this->assertSame(10, $f['qty']);
        $this->assertSame(30, $f['sold']);
        $this->assertEqualsWithDelta(10.0, $f['days_left'], 0.01);
        $this->assertSame(20, $f['suggested']); // 30 يوم × 1/يوم − 10
        $this->assertSame('ينفد قريباً', $f['reason']);
        $this->assertSame(4, $rows->firstWhere('item.id', $minq->id)['suggested']); // الحد الأدنى 10 − 6
        $this->assertNull($rows->firstWhere('item.id', $slow->id)); // 49 قطعة وبيع قطعة: كافٍ
        $this->assertCount(3, app(ShortageService::class)->list(null, 30, 30, null, true));

        $this->get(route('shortages.index'))->assertOk()->assertSee('شاحن سريع')->assertDontSee('كابل نادر');
        // من النواقص إلى نموذج الطلب: الأسطر المختارة فقط
        $this->get(route('purchase-requests.create', ['lines' => [
            ['item_id' => $fast->id, 'qty' => 20, 'pick' => 1], ['item_id' => $minq->id, 'qty' => 4]]]))->assertOk()->assertSee('"code":"C1"', false)->assertDontSee('"code":"C3"', false);

        // حفظ طلب: صنف موجود بآخر سعر شراء تلقائياً + صنف جديد غير معرّف
        $this->post(route('purchase-requests.store'), ['request_date' => now()->toDateString(), 'notes' => 'طلبية الأسبوع', 'lines' => [
            ['item_id' => $fast->id, 'qty' => 20],
            ['name' => 'شاحن مغناطيسي 15W', 'qty' => 5, 'unit_cost' => '35', 'sale_price' => '70'],
            ['name' => '', 'qty' => 3],
        ]])->assertRedirect();
        $pr = PurchaseRequest::with('lines')->latest('id')->first();
        $this->assertStringStartsWith('PR-', $pr->number);
        $this->assertCount(2, $pr->lines);
        $this->assertSame('22.000', $pr->lines[0]->unit_cost);
        $this->assertSame('45.000', $pr->lines[0]->sale_price);
        $this->assertSame(10, $pr->lines[0]->current_qty);
        $this->assertTrue($pr->lines[1]->isNewItem());
        $this->assertSame('615.000', $pr->total); // 20×22 + 5×35
        $this->get(route('purchase-requests.show', $pr))->assertOk()->assertSee('صنف جديد')->assertSee('تحويل إلى فاتورة شراء');
        $this->get(route('purchase-requests.show', ['pr' => $pr, 'export' => 'xlsx']))->assertOk();
        $this->get(route('purchase-requests.index'))->assertOk()->assertSee($pr->number);
        $this->get(route('purchase-requests.edit', $pr))->assertOk();
        $this->getJson(route('items.search', ['q' => 'شاحن', 'total_stock' => 1]))->assertJsonPath('0.stock_total', 10)->assertJsonPath('0.last_cost', '22.000');

        // التحويل لفاتورة شراء: الصنف المعرّف منسوخ والجديد يظهر للتعريف
        $this->get(route('purchases.create', ['kind' => 'local', 'copy' => 'request:'.$pr->id]))->assertOk()
            ->assertSee('طلب الشراء '.$pr->number)->assertSee('شاحن مغناطيسي 15W')->assertSee('name="purchase_request_id"', false);
        $this->post(route('purchases.store', 'local'), ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'purchase_request_id' => $pr->id,
            'lines' => [['item_id' => $fast->id, 'qty' => 20, 'unit_price' => '22']]])->assertRedirect();
        $pr->refresh();
        $this->assertSame('received', $pr->status);
        $this->assertNotNull($pr->purchase_invoice_id);
        // الطلب المغلق لا يُعدَّل
        $this->get(route('purchase-requests.edit', $pr))->assertForbidden();
    }

    public function test_status_flow_and_permissions(): void
    {
        $cat = ItemCategory::create(['name' => 'ك']);
        $it = Item::create(['code' => 'K1', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 10]);
        $pr = app(\App\Services\Purchasing\PurchaseRequestService::class)->save(['lines' => [['item_id' => $it->id, 'qty' => 3]]], $this->admin);
        $this->post(route('purchase-requests.status', $pr), ['status' => 'sent'])->assertRedirect();
        $this->assertSame('sent', $pr->fresh()->status);
        $this->post(route('purchase-requests.status', $pr), ['status' => 'cancelled'])->assertRedirect();
        $this->assertSame('cancelled', $pr->fresh()->status);
        $cashier = User::create(['name' => 'ك', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($cashier)->get(route('shortages.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('purchase-requests.index'))->assertForbidden();
        $purchaser = User::create(['name' => 'م', 'username' => 'p1', 'password' => 'x', 'role_id' => Role::where('key', 'purchaser')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($purchaser)->get(route('shortages.index'))->assertOk();
    }
}
