<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockDocumentService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** طلبات التجربة الأولى: جرد من إكسل، مستودع واحد للفرع، ميزان مراجعة بحساب رئيسي، صنف جديد من فاتورة المشتريات */
class UserRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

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
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1000]);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 50, 'barcode' => '222']);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '700'], ['item_id' => $this->case->id, 'qty' => 50, 'unit_cost' => '10']]]);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 't').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'count.xlsx', null, null, true);
    }

    public function test_stock_count_template_and_import(): void
    {
        $res = $this->get('/stock-count/template?warehouse_id='.$this->w1->id.'&in_stock=1')->assertOk();
        $reader = new Reader;
        $reader->open($res->baseResponse->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        $this->assertSame('الكمية الفعلية', $rows[0][5]);
        $this->assertCount(3, $rows); // العنوان + صنفان
        $this->assertContains([$this->case->code, 'كفر', '222', 'هواتف', 50, ''], array_map(fn ($r) => array_pad($r, 6, ''), $rows));

        // الكمية الفعلية: هاتف 8 (عجز 2)، الكفر بالباركود 30 + 25 في سطرين (فائض 5)، صنف غير موجود، كمية خاطئة، سطر بدون عدّ
        $file = $this->xlsx([
            ['كود الصنف', 'اسم الصنف', 'الباركود', 'القسم', 'الكمية في النظام', 'الكمية الفعلية'],
            ['P1', 'هاتف', '', 'هواتف', 10, 8],
            ['', '', '222', '', '', 30],
            ['', 'كفر', '', '', '', '25'],
            ['X9', 'صنف مجهول', '', '', '', 3],
            ['P1', 'هاتف', '', '', '', -1],
            ['P2', 'كفر', '', '', 50, ''],
        ]);
        $d = $this->post('/stock-count/import', ['file' => $file], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertEqualsCanonicalizing([['item_id' => $this->phone->id, 'counted_qty' => 8], ['item_id' => $this->case->id, 'counted_qty' => 55]], $d['lines']);
        $this->assertCount(2, $d['errors']);
        $this->assertSame(1, $d['skipped']);

        // التحميل يملأ شاشة التسوية ثم يُرحّل بنفس المسار العادي
        $this->post('/stock-docs/new/adjustment', ['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => collect($d['lines'])->all()])->assertRedirect();
        $this->assertSame(8, (int) StockBalance::where('item_id', $this->phone->id)->value('qty'));
        $this->assertSame(55, (int) StockBalance::where('item_id', $this->case->id)->value('qty'));

        $this->post('/stock-count/import', ['file' => $this->xlsx([['الكود', 'الكمية'], ['P1', 3]])], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'عمود «الكمية الفعلية» غير موجود. نزّل القالب من نفس الشاشة.']);
    }

    public function test_one_warehouse_per_branch_by_default(): void
    {
        $extra = Warehouse::create(['code' => 'W2', 'name' => 'مخزن خلفي', 'branch_id' => $this->w1->branch_id]);
        $this->assertSame([$this->w1->id], Warehouse::active()->pluck('id')->all());
        $this->get('/warehouses/create')->assertRedirect('/warehouses');
        $this->post('/warehouses', ['code' => 'W3', 'name' => 'ثالث', 'branch_id' => $this->w1->branch_id, 'is_active' => 1])->assertForbidden();
        $this->get('/stock-docs/new/transfer')->assertOk()->assertDontSee('مخزن خلفي');

        $settings = ['company_name' => 'محل', 'default_valuation_method' => 'average', 'multi_warehouse' => '1'];
        $this->put('/settings', $settings)->assertRedirect();
        $this->assertEqualsCanonicalizing([$this->w1->id, $extra->id], Warehouse::active()->pluck('id')->all());
        $this->get('/warehouses/create')->assertOk();

        // لا يُلغى التعدد ومستودع إضافي فيه بضاعة
        app(StockDocumentService::class)->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $extra->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 5]]]);
        $this->put('/settings', ['multi_warehouse' => '0'] + $settings)->assertSessionHasErrors('multi_warehouse');
        $this->assertSame('1', Setting::get('multi_warehouse'));
    }

    public function test_trial_balance_for_a_parent_account(): void
    {
        $customers = Account::bySystemKey('customers');
        $a = Account::create(['code' => '110701', 'name' => 'عميل أ', 'parent_id' => $customers->id, 'level' => $customers->level + 1, 'type' => $customers->type, 'is_group' => false]);
        $b = Account::create(['code' => '110702', 'name' => 'عميل ب', 'parent_id' => $customers->id, 'level' => $customers->level + 1, 'type' => $customers->type, 'is_group' => false]);
        $cash = Account::where('is_group', false)->where('code', 'like', '11%')->where('id', '!=', $a->id)->where('id', '!=', $b->id)->whereNull('currency_code')->first()
            ?? Account::where('is_group', false)->where('code', 'like', '11%')->whereNotIn('id', [$a->id, $b->id])->first();
        app(JournalService::class)->post(['entry_date' => now()->toDateString(), 'description' => 'بيع آجل', 'branch_id' => $this->w1->branch_id, 'lines' => [
            ['account_id' => $a->id, 'debit' => '300'], ['account_id' => $b->id, 'debit' => '200'], ['account_id' => $cash->id, 'credit' => '500'],
        ]]);
        $r = app(LedgerService::class)->trialBalance(now()->startOfYear()->toDateString(), now()->toDateString(), null, 99, true, $customers->id);
        $this->assertSame([$customers->id, $a->id, $b->id], array_map(fn ($x) => $x['account']->id, $r['rows']));
        $this->assertSame('500.000', $r['totals']['pd']);
        $this->assertNull($r['balanced']);
        $this->get('/reports/trial-balance?parent_id='.$customers->id)->assertOk()->assertSee('عميل أ')->assertSee('إجمالي العملاء')->assertDontSee('الميزان متوازن');
    }

    public function test_new_item_from_purchase_invoice(): void
    {
        $this->get('/purchases/new/local')->assertOk()->assertSee('صنف جديد');
        $d = $this->postJson('/items/quick', ['name' => 'سماعة بلوتوث', 'category_name' => 'سماعات', 'barcode' => '999111', 'sale_price' => 75])->assertCreated()->json();
        $item = Item::find($d['id']);
        $this->assertSame('سماعات', $item->category->name);
        $this->assertSame('999111', $item->barcode);
        $this->assertSame('قطعة', $item->unit);
        $this->assertStringStartsWith('P', $item->code);
        $this->postJson('/items/quick', ['name' => 'سماعة 2', 'category_id' => $item->category_id, 'barcode' => '222'])->assertStatus(422)->assertJsonValidationErrors('barcode');
        $this->postJson('/items/quick', ['name' => 'سماعة بلوتوث', 'category_id' => $item->category_id])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/items/quick', ['name' => 'بدون قسم'])->assertStatus(422)->assertJsonValidationErrors('category_id');

        $cashier = User::create(['name' => 'ك', 'username' => 'k', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($cashier)->postJson('/items/quick', ['name' => 'ممنوع', 'category_id' => $item->category_id])->assertForbidden();
    }

    public function test_pos_wording_and_searchable_ledger(): void
    {
        $this->get('/sales/new/pos')->assertOk()->assertSee('دفع متعدد')->assertSee('المتبقي')->assertDontSee('تقسيم الدفع');
        $this->get('/reports/ledger')->assertOk()->assertSee('data-searchable', false);
    }
}
