<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\StockDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Export\PageExporter;
use App\Services\Inventory\StockDocumentService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** تصدير التقارير والفواتير إلى Excel و PDF */
class ExportTest extends TestCase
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
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $phone = Item::create(['code' => 'P1', 'name' => 'هاتف سامسونج', 'category_id' => $cat->id, 'sale_price' => 1450]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $w->id,
            'lines' => [['item_id' => $phone->id, 'qty' => 3, 'unit_cost' => '1100.5']]]);
    }

    private function readXlsx(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 't').'.xlsx';
        file_put_contents($path, $content);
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
        @unlink($path);

        return $rows;
    }

    public function test_trial_balance_exports_to_excel_with_numbers(): void
    {
        $r = $this->get('/reports/trial-balance?export=xlsx');
        $r->assertOk();
        $this->assertStringContainsString('spreadsheetml', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $rows = $this->readXlsx($r->streamedContent());
        $this->assertSame('ميزان المراجعة', $rows[0][0]);
        $flat = collect($rows)->flatten();
        $this->assertTrue($flat->contains('الرصيد الافتتاحي'));
        $this->assertTrue($flat->contains(3301.5), 'المبالغ تُكتب أرقاماً');
        $this->assertFalse($flat->contains('عرض'), 'أزرار الشاشة لا تُصدَّر');
    }

    public function test_ledger_and_document_export_to_pdf(): void
    {
        $inv = Account::where('system_key', 'inventory')->value('id');
        $r = $this->get('/reports/ledger?account_id='.$inv.'&export=pdf');
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $doc = StockDocument::first();
        $r = $this->get('/stock-docs/'.$doc->id.'?export=pdf&inline=1');
        $r->assertOk();
        $this->assertStringContainsString('inline', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $html = (new PageExporter)->load($this->get('/stock-docs/'.$doc->id)->getContent());
        $this->assertStringContainsString('هاتف سامسونج', $html->pdfHtml());
    }

    public function test_export_respects_permissions_and_route_list(): void
    {
        $this->get('/reports/trial-balance')->assertSee('تصدير');
        $this->get('/?export=xlsx')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');

        $cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'branch_id' => $this->b1->id, 'role_id' => Role::where('key', 'cashier')->value('id')]);
        $this->actingAs($cashier)->get('/reports/trial-balance?export=xlsx')->assertForbidden();
    }

    public function test_numbers_are_recognised(): void
    {
        $this->assertSame(1234.5, PageExporter::number('1,234.500'));
        $this->assertSame(-12.25, PageExporter::number('-12.25'));
        $this->assertSame(-7.0, PageExporter::number('(7.000)'));
        $this->assertNull(PageExporter::number('2026-01-01'));
        $this->assertNull(PageExporter::number('1101'));
    }
}
