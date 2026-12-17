<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Role;
use App\Models\StockDocument;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class InventoryHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function as(string $username): User
    {
        $u = User::where('username', $username)->firstOrFail();
        if ($u->role?->key === 'cashier') {
            // الكاشير بلا صلاحية المخزون افتراضياً؛ هنا يمنحه المدير «عرض الأصناف» دون التكلفة
            $u->role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('key', 'inventory.view')->pluck('id'));
            $u->unsetRelation('role');
        }
        $this->actingAs($u);

        return $u;
    }

    public function test_admin_can_open_all_inventory_screens(): void
    {
        $this->as('admin');
        $item = Item::first();
        $doc = StockDocument::first();
        foreach (['/items', '/items/create', "/items/{$item->id}", "/items/{$item->id}/edit", '/categories', '/warehouses', '/warehouses/create',
            '/stock-docs', "/stock-docs/{$doc->id}", '/stock-docs/new/transfer', '/stock-docs/new/adjustment', '/stock-docs/new/opening',
            '/reports/stock', '/reports/stock?method=fifo&filter=all', '/reports/stock?filter=low'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_stock_report_reconciles_with_general_ledger(): void
    {
        $this->as('admin');
        $this->get('/reports/stock')->assertOk()->assertSee('مطابق')->assertDontSee('فرق ');
    }

    public function test_cashier_sees_items_without_costs_and_cannot_post_documents(): void
    {
        $this->as('cashier1');
        $item = Item::first();
        $this->get('/items')->assertOk();
        $this->get("/items/{$item->id}")->assertOk()->assertDontSee('تكلفة الوحدة');
        $this->get('/stock-docs/new/adjustment')->assertForbidden();
        $this->post('/stock-docs/new/transfer', [])->assertForbidden();
        $this->get('/reports/stock')->assertForbidden();
        $json = $this->getJson('/items/search?q='.$item->barcode)->assertOk()->json();
        $this->assertNull($json[0]['unit_cost']);
    }

    public function test_search_by_barcode_returns_exact_item_with_warehouse_qty(): void
    {
        $this->as('admin');
        $item = Item::where('barcode', '8806095300001')->first();
        $wh = Warehouse::where('code', 'WB1')->first();
        $json = $this->getJson("/items/search?q=8806095300001&warehouse_id={$wh->id}")->json();
        $this->assertCount(1, $json);
        $this->assertSame($item->id, $json[0]['id']);
        $this->assertSame(12, $json[0]['qty']); // 8 افتتاحي + 5 من فاتورة المشتريات التجريبية − 1 مبيعات
    }

    public function test_create_item_with_image(): void
    {
        $this->as('admin');
        $cat = \App\Models\ItemCategory::first();
        $this->post('/items', [
            'code' => 'P90001', 'name' => 'صنف تجريبي', 'category_id' => $cat->id, 'unit' => 'قطعة',
            'sale_price' => '12.5', 'image' => UploadedFile::fake()->image('p.png', 1200, 900),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = Item::where('code', 'P90001')->first();
        $this->assertNotNull($item->image);
        $path = public_path('uploads/items/'.$item->image);
        $this->assertFileExists($path);
        [$w] = getimagesize($path);
        $this->assertLessThanOrEqual(600, $w);
        @unlink($path);
    }

    public function test_transfer_via_http_and_branch_restriction(): void
    {
        $this->as('admin');
        $w1 = Warehouse::where('code', 'WB1')->first();
        $w2 = Warehouse::where('code', 'WB2')->first();
        $item = Item::where('code', 'P00006')->first();
        $this->post('/stock-docs/new/transfer', ['doc_date' => now()->toDateString(), 'warehouse_id' => $w1->id, 'to_warehouse_id' => $w2->id,
            'lines' => [['item_id' => $item->id, 'qty' => 5]]])->assertRedirect()->assertSessionHas('success');

        // مستخدم مقيد بالفرع الثاني لا يصرف من مستودع الفرع الأول
        $role = Role::create(['key' => 'store_keeper', 'name' => 'أمين مخزن']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('key', ['inventory.view', 'stock.transfer'])->pluck('id'));
        $u = User::create(['name' => 'أمين', 'username' => 'keeper', 'password' => 'secret12', 'role_id' => $role->id, 'branch_id' => $w2->branch_id]);
        $this->actingAs($u);
        $this->post('/stock-docs/new/transfer', ['doc_date' => now()->toDateString(), 'warehouse_id' => $w1->id, 'to_warehouse_id' => $w2->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1]]])->assertForbidden();
    }

    public function test_insufficient_stock_shows_error_and_keeps_lines(): void
    {
        $this->as('admin');
        $w1 = Warehouse::where('code', 'WB1')->first();
        $w2 = Warehouse::where('code', 'WB2')->first();
        $item = Item::where('code', 'P00004')->first();
        $this->from('/stock-docs/new/transfer')->post('/stock-docs/new/transfer', ['doc_date' => now()->toDateString(), 'warehouse_id' => $w1->id, 'to_warehouse_id' => $w2->id,
            'lines' => [['item_id' => $item->id, 'qty' => 999]]])->assertRedirect('/stock-docs/new/transfer')->assertSessionHasErrors('accounting');
        $this->get('/stock-docs/new/transfer')->assertSee($item->name);
    }

    public function test_item_quick_view_shows_balance_and_movements(): void
    {
        $this->as('admin');
        $item = Item::where('code', 'P00003')->first();
        $this->get("/items/{$item->id}/quick")->assertOk()
            ->assertSee($item->name)->assertSee('نقل — صادر')->assertSee('رصيد افتتاحي')->assertSee('صفحة كاملة / طباعة');
        $this->get('/stock-docs/'.StockDocument::where('type', 'transfer')->value('id'))->assertSee('data-item-quick', false);
    }

    public function test_item_ledger_report_and_card(): void
    {
        $this->as('admin');
        $item = Item::where('code', 'P00003')->first();
        $this->get('/reports/item-ledger')->assertOk()->assertSee('اختر صنفاً');
        $this->get('/reports/item-ledger?item_id='.$item->id)->assertOk()
            ->assertSee('رصيد أول المدة')->assertSee('المجموع والرصيد الختامي')->assertSee('TR-', false)->assertSee('إلى ');
        $this->get("/items/{$item->id}?from=".now()->addDay()->toDateString())->assertOk()->assertSee('لا توجد حركات في هذه الفترة');
        // الكاشير يفتح حركة الصنف لفرعه فقط وبدون تكلفة
        $this->as('cashier1');
        $this->get('/reports/item-ledger?item_id='.$item->id)->assertOk()->assertSee('رصيد أول المدة')->assertDontSee('رصيد القيمة')->assertDontSee('مستودع الفرع الثاني</option>', false);
    }

    public function test_quick_view_respects_branch_permissions_and_scope(): void
    {
        $item = Item::where('code', 'P00003')->first();
        [$w1, $w2] = Warehouse::orderBy('id')->take(2)->get()->all();

        // مستخدم الفرع الأول لا يرى مستودع الفرع الثاني ولو طلبه
        $u = $this->as('cashier1');
        $this->assertSame($w1->branch_id, $u->branch_id);
        $this->get("/items/{$item->id}/quick?scope=w{$w2->id}")->assertOk()
            ->assertSee($w1->name)->assertDontSee('<option value="w'.$w2->id.'"', false)->assertDontSee('من '.$w1->name);

        // المدير يختار الفرع المطلوب
        $this->as('admin');
        $this->get("/items/{$item->id}/quick")->assertOk()->assertSee('كل الفروع والمستودعات')->assertSee('كل مستودعات');
        $r = $this->get("/items/{$item->id}/quick?scope=b{$w2->branch_id}&from=2026-01-01&to=".now()->toDateString())->assertOk();
        $r->assertSee('من '.$w1->name)->assertDontSee('إلى '.$w2->name);
    }

    public function test_cashier_quick_view_hides_cost(): void
    {
        $this->as('cashier1');
        $item = Item::where('code', 'P00003')->first();
        $this->get("/items/{$item->id}/quick")->assertOk()->assertDontSee('آخر تكلفة');
    }

    public function test_copy_document_prefills_new_document(): void
    {
        $this->as('admin');
        $transfer = StockDocument::where('type', 'transfer')->first();
        $res = $this->get("/stock-docs/new/transfer?copy=stock:{$transfer->id}")->assertOk()->assertSee('منسوخ من')->assertSee('نسخة من '.$transfer->number);
        $lines = $res->viewData('oldLines');
        $this->assertCount($transfer->lines->count(), $lines);
        $this->assertSame($transfer->lines[0]->qty, $lines[0]['qty']);
        $this->assertArrayNotHasKey('unit_cost', $lines[0]);

        // إلى الجرد: الأصناف فقط بدون كميات
        $lines = $this->get("/stock-docs/new/adjustment?copy=stock:{$transfer->id}")->assertOk()->viewData('oldLines');
        $this->assertArrayNotHasKey('qty', $lines[0]);

        // إلى الأرصدة الافتتاحية: مع التكلفة
        $opening = StockDocument::where('type', 'opening')->first();
        $lines = $this->get("/stock-docs/new/opening?copy=stock:{$opening->id}")->assertOk()->viewData('oldLines');
        $this->assertSame($opening->lines->count(), $lines->count());
        $this->assertSame($opening->lines[0]->unit_cost, $lines[0]['unit_cost']);
    }

    public function test_copy_from_another_branch_document_is_forbidden(): void
    {
        $opening = StockDocument::where('type', 'opening')->where('branch_id', Warehouse::where('code', 'WB2')->value('branch_id'))->first();
        $role = Role::create(['key' => 'keeper2', 'name' => 'أمين']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('key', ['inventory.view', 'stock.transfer'])->pluck('id'));
        $this->actingAs(User::create(['name' => 'x', 'username' => 'k1', 'password' => 'secret12', 'role_id' => $role->id,
            'branch_id' => Warehouse::where('code', 'WB1')->value('branch_id')]));
        $this->get("/stock-docs/new/transfer?copy=stock:{$opening->id}")->assertForbidden();
    }
}
