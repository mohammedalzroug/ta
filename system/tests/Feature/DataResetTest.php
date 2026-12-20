<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Inventory\StockDocumentService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تصفير البيانات لبدء العمل الرسمي واسم الشركة */
class DataResetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $b1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($this->b1);
        $w = Warehouse::ensureDefaultFor($this->b1);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'secret1', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->actingAs($this->admin);
        $item = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => ItemCategory::create(['name' => 'هواتف'])->id, 'sale_price' => 100]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $w->id,
            'lines' => [['item_id' => $item->id, 'qty' => 3, 'unit_cost' => '50']]]);
    }

    public function test_only_admin_and_with_confirmation(): void
    {
        $acc = User::create(['name' => 'محاسب', 'username' => 'acc', 'password' => 'x', 'role_id' => Role::where('key', 'accountant')->value('id')]);
        $this->actingAs($acc)->get('/settings/reset')->assertForbidden();
        $this->actingAs($this->admin)->get('/settings/reset')->assertOk()->assertSee('حذف الحركات فقط');
        $this->post('/settings/reset', ['mode' => 'transactions', 'confirm' => 'نعم', 'current_password' => 'secret1'])->assertSessionHasErrors('confirm');
        $this->post('/settings/reset', ['mode' => 'transactions', 'confirm' => 'تصفير', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_reset_transactions_keeps_master_data(): void
    {
        $this->post('/settings/reset', ['mode' => 'transactions', 'confirm' => 'تصفير', 'current_password' => 'secret1', 'company_name' => 'شركة الأمل'])
            ->assertRedirect(route('dashboard'));
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(0, StockBalance::count());
        $this->assertSame(1, Item::count());
        $this->assertTrue(User::where('username', 'boss')->exists());
        $this->assertSame('شركة الأمل', company_name());
        $this->get('/')->assertSee('شركة الأمل');
    }

    public function test_full_reset_creates_admin_and_branch(): void
    {
        $this->post('/settings/reset', ['mode' => 'all', 'confirm' => 'تصفير', 'current_password' => 'secret1',
            'company_name' => 'شركة رسمية', 'branch_name' => 'فرع طرابلس', 'admin_name' => 'صاحب المحل',
            'username' => 'owner', 'password' => 'pass1234', 'password_confirmation' => 'pass1234', 'keep_settings' => '1'])
            ->assertRedirect(route('login'));
        $this->assertSame(0, Item::count());
        $this->assertSame(['owner'], User::pluck('username')->all());
        $this->assertSame(['فرع طرابلس'], Branch::pluck('name')->all());
        $this->assertSame(1, Warehouse::count());
        $this->assertSame('شركة رسمية', Setting::get('company_name'));
        $this->assertGreaterThan(20, \App\Models\Account::count());
        $this->post('/login', ['username' => 'owner', 'password' => 'pass1234'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_default_company_name(): void
    {
        Setting::put('company_name', '');
        $this->assertSame('اسم الشركة', company_name());
    }

    /** كل جدول جديد إما بيانات أساسية تبقى، أو حركات تُحذف عند التصفير — لا يُنسى جدول */
    public function test_every_table_is_classified_for_reset(): void
    {
        $master = ['accounts', 'asset_categories', 'branches', 'commission_rules', 'currencies', 'customers', 'delivery_companies', 'employees',
            'exchange_rates', 'fiscal_years', 'item_barcodes', 'item_categories', 'items', 'migrations', 'password_reset_tokens', 'permission_role',
            'permissions', 'printers', 'roles', 'sessions', 'settings', 'suppliers', 'users', 'warehouses'];
        $tables = collect(\Illuminate\Support\Facades\Schema::getTableListing())->map(fn ($t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t)
            ->reject(fn ($t) => str_starts_with($t, 'sqlite_'));
        $unknown = $tables->diff($master)->diff(\App\Services\System\DataResetService::TRANSACTION_TABLES)->values()->all();
        $this->assertSame([], $unknown, 'جداول غير مصنفة في التصفير: '.implode(', ', $unknown));
    }
}
