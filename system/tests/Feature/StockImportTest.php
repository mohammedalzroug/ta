<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\LedgerService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class StockImportTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $w1;

    private Item $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->actingAs(User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]));
        $cat = ItemCategory::create(['name' => 'كفرات']);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر سيليكون', 'category_id' => $cat->id, 'sale_price' => 15, 'barcode' => '111']);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'old-system.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_template_download_has_headers_and_items(): void
    {
        $r = $this->get(route('stock-import.template', ['items' => 1]))->assertOk();
        $path = $r->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        $this->assertSame('كود الصنف', $rows[0][0]);
        $this->assertSame('P2', $rows[1][0]);
        $this->get(route('stock-import.create'))->assertOk();
    }

    public function test_preview_then_import_creates_items_and_opening_entry(): void
    {
        $head = ['اسم الصنف', 'كود الصنف', 'القسم', 'الباركود', 'الكمية', 'تكلفة الوحدة', 'سعر البيع']; // ترتيب مختلف عن القالب
        $file = $this->xlsx([$head,
            ['كفر سيليكون', '', '', '', 10, 4, 18],           // موجود بالاسم
            ['', 'X', '', '111', 5, 6, ''],                   // موجود بالباركود ← يُدمج: 15 بمتوسط 4.667
            ['هاتف قديم مستعمل', 'OLD-9', 'هواتف مستعملة', '999', '٢', '٣٥٠', 500], // جديد بأرقام عربية
            ['شاحن', '', '', '', 0, 5, ''],                    // بدون كمية: يُتجاهل
        ]);
        $r = $this->post(route('stock-import.preview'), ['file' => $file, 'warehouse_id' => $this->w1->id, 'doc_date' => now()->toDateString(), 'create_items' => 1, 'update_prices' => 1])
            ->assertOk()->assertSee('هاتف قديم مستعمل');
        $p = $r->viewData('p');
        $this->assertSame(0, $p['errors']);
        $this->assertCount(3, $p['rows']);
        $this->assertSame(1, $p['new']);
        $this->assertSame(17, $p['qty']);
        $this->assertSame(770000, $p['value']); // 40 + 30 + 700

        $this->post(route('stock-import.store'), ['token' => $r->viewData('token')])->assertRedirect();
        $new = Item::where('code', 'OLD-9')->first();
        $this->assertNotNull($new);
        $this->assertSame('هواتف مستعملة', $new->category->name);
        $this->assertSame('500.000', $new->sale_price);
        $this->assertSame('18.000', $this->case->fresh()->sale_price);
        $this->assertSame(15, (int) StockBalance::where('item_id', $this->case->id)->value('qty'));
        $this->assertSame(2, (int) StockBalance::where('item_id', $new->id)->value('qty'));
        $ledger = app(LedgerService::class);
        $this->assertSame('770.000', $ledger->balance(Account::bySystemKey('inventory.branch.'.$this->w1->branch_id)));
        $this->assertSame('770.000', ltrim($ledger->balance(Account::bySystemKey('opening_balances')), '-'));
        // الرمز يُستخدم مرة واحدة
        $this->post(route('stock-import.store'), ['token' => $r->viewData('token')])->assertSessionHasErrors('file');
    }

    public function test_errors_block_import(): void
    {
        $file = $this->xlsx([['اسم الصنف', 'الكمية', 'تكلفة الوحدة'], ['صنف غير موجود', 3, 10], ['كفر سيليكون', 2.5, -1]]);
        $r = $this->post(route('stock-import.preview'), ['file' => $file, 'warehouse_id' => $this->w1->id, 'doc_date' => now()->toDateString()])->assertOk();
        $this->assertSame(2, $r->viewData('p')['errors']);
        $r->assertSee('الصنف غير موجود في المنظومة')->assertDontSee('ترحيل الرصيد الافتتاحي</button>', false);
        $this->post(route('stock-import.preview'), ['file' => $this->xlsx([['الاسم', 'العدد']]), 'warehouse_id' => $this->w1->id, 'doc_date' => now()->toDateString()])
            ->assertSessionHasErrors();
    }
}
