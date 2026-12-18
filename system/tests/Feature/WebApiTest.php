<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Inventory\StockDocumentService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الربط مع الموقع الإلكتروني (أرصدة وأسعار، قراءة فقط) واسم المنظومة */
class WebApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Item $phone;

    private Item $case;

    private Item $hidden;

    private Branch $b2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        $this->b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        foreach ([$b1, $this->b2] as $b) {
            app(AccountService::class)->ensureBranchAccounts($b);
        }
        $w1 = Warehouse::ensureDefaultFor($b1);
        $w2 = Warehouse::ensureDefaultFor($this->b2);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف سامسونج', 'category_id' => $cat->id, 'sale_price' => 1450, 'barcode' => '880001']);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 25]);
        $this->hidden = Item::create(['code' => 'P3', 'name' => 'صنف داخلي', 'category_id' => $cat->id, 'sale_price' => 10, 'web_visible' => false]);
        Item::create(['code' => 'P4', 'name' => 'صنف موقوف', 'category_id' => $cat->id, 'sale_price' => 10, 'is_active' => false]);
        $docs = app(StockDocumentService::class);
        $docs->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $w1->id, 'lines' => [
            ['item_id' => $this->phone->id, 'qty' => 2, 'unit_cost' => '1100'], ['item_id' => $this->hidden->id, 'qty' => 5, 'unit_cost' => '1']]]);
        $docs->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $w2->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 6, 'unit_cost' => '1100']]]);
        Setting::put('web_api_key', 'rsn_test_key');
    }

    private function api(string $path, array $headers = [])
    {
        return $this->getJson('/api/v1'.$path, ['X-Api-Key' => 'rsn_test_key'] + $headers);
    }

    public function test_disabled_or_wrong_key_is_refused(): void
    {
        $this->api('/items')->assertStatus(503);
        Setting::put('web_api_enabled', '1');
        $this->getJson('/api/v1/items')->assertStatus(401);
        $this->getJson('/api/v1/items', ['X-Api-Key' => 'wrong'])->assertStatus(401);
        $this->getJson('/api/v1/items?key=rsn_test_key')->assertOk();
    }

    public function test_items_show_price_and_availability_without_costs(): void
    {
        Setting::put('web_api_enabled', '1');
        $r = $this->api('/items')->assertOk()->assertJsonPath('meta.total', 2);
        $names = collect($r->json('data'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['هاتف سامسونج', 'كفر'], $names);
        $phone = collect($r->json('data'))->firstWhere('code', 'P1');
        $this->assertSame('1450.000', $phone['price']['lyd']);
        $this->assertSame(['status' => 'in_stock', 'label' => 'متوفر'], $phone['availability']); // بدون عدد افتراضياً
        $this->assertSame('out_of_stock', collect($r->json('data'))->firstWhere('code', 'P2')['availability']['status']);
        $this->assertStringNotContainsString('1100', $r->getContent()); // لا تكلفة
        $this->assertStringNotContainsString('last_cost', $r->getContent());

        $this->api('/items?in_stock=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'P1');
        $this->api('/items?q=سامسونج')->assertJsonPath('meta.total', 1);
        $this->api('/items/880001')->assertOk()->assertJsonPath('data.code', 'P1');
        $this->api('/items/P3')->assertNotFound();
        $this->api('/categories')->assertJsonPath('data.0.name', 'هواتف')->assertJsonPath('data.0.items', 2);
    }

    public function test_qty_mode_branches_and_usd_price(): void
    {
        Setting::put('web_api_enabled', '1');
        Setting::put('web_api_qty_mode', 'qty');
        Setting::put('web_api_by_branch', '1');
        Setting::put('web_api_usd', '1');
        Setting::put('web_api_low', '3');
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => now()->toDateString(), 'rate' => '7.2500']);
        $p = $this->api('/items/P1')->assertOk()->json('data');
        $this->assertSame(8, $p['availability']['qty']);
        $this->assertSame('200.00', $p['price']['usd']);
        $this->assertSame([['branch' => 'الأول', 'status' => 'low_stock', 'label' => 'كمية محدودة', 'qty' => 2],
            ['branch' => 'الثاني', 'status' => 'in_stock', 'label' => 'متوفر', 'qty' => 6]], $p['branches']);
        // فرع واحد فقط
        Setting::put('web_api_branches', (string) $this->b2->id);
        $this->assertSame(6, $this->api('/items/P1')->json('data.availability.qty'));
    }

    public function test_cors_only_for_allowed_site(): void
    {
        Setting::put('web_api_enabled', '1');
        Setting::put('web_api_origins', 'https://myshop.ly');
        $this->api('/items', ['Origin' => 'https://myshop.ly'])->assertHeader('Access-Control-Allow-Origin', 'https://myshop.ly');
        $this->assertFalse($this->api('/items', ['Origin' => 'https://evil.example'])->headers->has('Access-Control-Allow-Origin'));
        $this->call('OPTIONS', '/api/v1/items', [], [], [], ['HTTP_ORIGIN' => 'https://myshop.ly'])->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Headers', 'X-Api-Key, Content-Type, Accept');
    }

    public function test_settings_page_key_and_item_visibility_switch(): void
    {
        Setting::put('web_api_key', '');
        $this->put('/settings/web-api', ['web_api_enabled' => '1', 'web_api_qty_mode' => 'status', 'web_api_low' => '2', 'web_api_origins' => 'https://myshop.ly/'])->assertSessionHasNoErrors();
        $key = setting('web_api_key');
        $this->assertStringStartsWith('rsn_', $key);
        $this->assertSame('https://myshop.ly', setting('web_api_origins'));
        $this->get('/settings/web-api')->assertOk()->assertSee($key)->assertSee('raseen-stock.js');
        $this->post('/settings/web-api/key')->assertRedirect();
        $this->assertNotSame($key, setting('web_api_key'));
        $this->put('/settings/web-api', ['web_api_qty_mode' => 'status', 'web_api_low' => '2', 'web_api_origins' => 'myshop'])->assertSessionHasErrors('web_api_origins');

        $this->get("/items/{$this->phone->id}/edit")->assertOk()->assertSee('يظهر في الموقع الإلكتروني');
    }

    public function test_product_name_and_logo(): void
    {
        $this->get('/')->assertSee('رَصين')->assertSee('img/raseen-mark.svg');
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('رَصين')->assertSee('— رَصين ERP', false);
    }
}
