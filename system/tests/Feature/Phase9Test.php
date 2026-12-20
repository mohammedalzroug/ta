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
use App\Models\Warranty;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\IntegrityChecker;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** العهد، تقارير الأرباح ومبيعات الأصناف، إتلاف المخزون، الضمان، باركود الرصيد الافتتاحي */
class Phase9Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $w1;

    private ItemCategory $phones;

    private ItemCategory $acc;

    private Item $phone;

    private Item $charger;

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
        $this->phones = ItemCategory::create(['name' => 'هواتف']);
        $this->acc = ItemCategory::create(['name' => 'إكسسوارات']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'سامسونج A15', 'category_id' => $this->phones->id, 'sale_price' => 1000, 'track_imei' => true,
            'warranty_period' => 12, 'warranty_unit' => 'month']);
        $this->charger = Item::create(['code' => 'C1', 'name' => 'شاحن', 'category_id' => $this->acc->id, 'sale_price' => 50]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [
            ['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '800'], ['item_id' => $this->charger->id, 'qty' => 20, 'unit_cost' => '20']]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bal(string|Account $a): string
    {
        return app(LedgerService::class)->balance($a instanceof Account ? $a : Account::bySystemKey($a));
    }

    private function assertIntegrity(): void
    {
        $checker = app(IntegrityChecker::class);
        $checker->run();
        $this->assertTrue($checker->passed(), collect($checker->run())->reject(fn ($x) => $x['ok'])->map(fn ($x) => $x['title'].': '.implode(' | ', $x['details']))->implode("\n"));
    }

    public function test_custody_issue_settle_with_purchase_expense_and_refund(): void
    {
        $this->post(route('custody.store'), ['name' => 'أحمد المندوب'])->assertRedirect();
        $c = Account::where('name', 'عهدة أحمد المندوب')->firstOrFail();
        $this->assertSame(Account::bySystemKey('custodies')->id, $c->parent_id);
        $this->get(route('custody.index'))->assertOk()->assertSee('عهدة أحمد المندوب');

        // صرف 1000 من الصندوق
        $this->post(route('custody.move', [$c, 'issue']), ['date' => now()->toDateString(), 'amount' => '1000', 'account_id' => $this->cash()->id])->assertSessionHas('success');
        $this->assertSame('1000.000', $this->bal($c));
        $this->assertSame('49000.000', $this->bal($this->cash()));

        // شراء بضاعة 600 من العهدة (لا يمس الصندوق)
        $this->get(route('purchases.create', 'local'))->assertOk()->assertSee('من عهدة');
        $this->post(route('purchases.store', 'local'), ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'payments' => [['method' => 'custody', 'account_id' => $c->id]], 'lines' => [['item_id' => $this->charger->id, 'qty' => 30, 'unit_price' => '20']]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('400.000', $this->bal($c));
        $this->assertSame('49000.000', $this->bal($this->cash()));
        // لا يُشترى من العهدة بأكثر من رصيدها
        $this->post(route('purchases.store', 'local'), ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'payments' => [['method' => 'custody', 'account_id' => $c->id]], 'lines' => [['item_id' => $this->charger->id, 'qty' => 30, 'unit_price' => '20']]])
            ->assertSessionHasErrors();
        $this->assertSame('400.000', $this->bal($c));

        // مصروف نقل 50 ثم رد الباقي 350
        // مبلغ بحروف: رسالة واضحة وليس خطأ خادم
        $this->post(route('custody.move', [$c, 'expense']), ['date' => now()->toDateString(), 'amount' => 'abc', 'account_id' => Account::bySystemKey('exp_misc')->id])
            ->assertRedirect()->assertSessionHasErrors('amount');
        // لا يُصرف من العهدة على حسابات النظام (تكلفة المبيعات مثلاً)
        $this->post(route('custody.move', [$c, 'expense']), ['date' => now()->toDateString(), 'amount' => '10', 'account_id' => Account::bySystemKey('cogs')->id])->assertSessionHasErrors();
        $transport = Account::bySystemKey('exp_misc');
        $this->post(route('custody.move', [$c, 'expense']), ['date' => now()->toDateString(), 'amount' => '50', 'account_id' => $transport->id, 'notes' => 'نقل'])->assertSessionHas('success');
        $this->post(route('custody.move', [$c, 'refund']), ['date' => now()->toDateString(), 'amount' => '400', 'account_id' => $this->cash()->id])->assertSessionHasErrors();
        $this->post(route('custody.move', [$c, 'refund']), ['date' => now()->toDateString(), 'amount' => '350', 'account_id' => $this->cash()->id])->assertSessionHas('success');
        $this->assertSame('0.000', $this->bal($c));
        $this->assertSame('49350.000', $this->bal($this->cash()));
        $this->assertSame('50.000', $this->bal($transport));
        $this->get(route('custody.show', $c))->assertOk()->assertSee('فاتورة')->assertSee('مسوّاة بالكامل');
        // الكاشير لا يرى العهد
        $cashier = User::create(['name' => 'ك', 'username' => 'k', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($cashier)->get(route('custody.index'))->assertForbidden();
        $this->actingAs($this->admin);
        $this->assertIntegrity();
    }

    public function test_damage_document_writes_off_stock_at_cost(): void
    {
        $this->get(route('stock-docs.create', 'damage'))->assertOk()->assertSee('سبب التلف');
        $this->post(route('stock-docs.store', 'damage'), ['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'notes' => 'جرد التالف',
            'lines' => [['item_id' => $this->charger->id, 'qty' => 3, 'notes' => 'كسر']]])->assertRedirect();
        $this->assertSame(17, (int) StockBalance::where('item_id', $this->charger->id)->value('qty'));
        $this->assertSame('60.000', $this->bal('exp_inventory_damage'));
        $this->assertSame('8340.000', $this->bal('inventory.branch.'.$this->w1->branch_id)); // 8000 + 400 − 60
        // لا يُتلف أكثر من الرصيد
        $this->post(route('stock-docs.store', 'damage'), ['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->charger->id, 'qty' => 50]]])->assertSessionHasErrors();
        $doc = \App\Models\StockDocument::where('type', 'damage')->first();
        $this->get(route('stock-docs.show', $doc))->assertOk()->assertSee('قيمة التالف')->assertSee('كسر');
        $this->get(route('reports.item-ledger', ['item_id' => $this->charger->id]))->assertOk()->assertSee('إتلاف');
        $this->assertIntegrity();
    }

    public function test_warranty_registered_on_sale_shown_and_released_on_return(): void
    {
        $this->get(route('items.edit', $this->phone))->assertOk()->assertSee('عليه ضمان');
        $inv = app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'customer_name' => 'سالم', 'customer_phone' => '0911000000',
            'lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'imei' => '351111111111111, 352222222222222'], ['item_id' => $this->charger->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => '2050', 'account_id' => $this->cash()->id]]], $this->admin);
        $this->assertSame(2, Warranty::count()); // الشاحن بلا ضمان
        $w = Warranty::where('imei', '352222222222222')->first();
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateString(), $w->end_date->toDateString());
        $this->assertSame('12 شهر', $w->period_label);
        $this->assertTrue($w->isValid());
        $line = $inv->lines->firstWhere('item_id', $this->phone->id);
        $this->assertNotNull($line->fresh()->warranty_until);
        $this->get(route('sales.show', $inv))->assertOk()->assertSee('ضمان حتى');
        $this->get(route('sales.receipt', $inv))->assertOk()->assertSee('ضمان 12 شهر');

        // التحقق من قائمة الضمانات بالـ IMEI والهاتف
        $this->get(route('warranties.index', ['q' => '352222222222222']))->assertOk()->assertSee('سالم')->assertSee('ساري');
        $this->get(route('warranties.index', ['q' => '0911000000', 'status' => 'all']))->assertOk()->assertSee('351111111111111');
        $this->getJson(route('sales-returns.lookup', ['number' => $inv->number]))->assertOk()->assertJsonPath('lines.0.warranty_valid', true);

        // مرتجع جهاز واحد بالـ IMEI: ضمانه فقط يُغلق
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id,
            'lines' => [['invoice_line_id' => $line->id, 'qty' => 1, 'imei' => '352222222222222']]], $this->admin);
        $this->assertSame('returned', $w->fresh()->status);
        $this->assertSame('active', Warranty::where('imei', '351111111111111')->value('status'));
        $this->get(route('warranties.index', ['status' => 'returned']))->assertOk()->assertSee('352222222222222');

        // بعد انتهاء المدة يظهر منتهياً
        $this->travel(13)->months();
        $this->assertFalse(Warranty::where('imei', '351111111111111')->first()->isValid());
        $this->get(route('warranties.index', ['status' => 'expired']))->assertOk()->assertSee('351111111111111')->assertSee('منتهي الضمان');
        $this->travelBack();

        // الكاشير يصل لقائمة الضمانات
        $cashier = User::create(['name' => 'ك', 'username' => 'k', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($cashier)->get(route('warranties.index'))->assertOk();
    }

    public function test_profit_and_item_sales_reports_with_periods_categories_and_warehouses(): void
    {
        $b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        app(AccountService::class)->ensureBranchAccounts($b2);
        $w2 = Warehouse::ensureDefaultFor($b2);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $w2->id, 'lines' => [
            ['item_id' => $this->charger->id, 'qty' => 10, 'unit_cost' => '20']]]);
        $sell = fn ($wh, $lines, $amount, $date = null) => app(SalesService::class)->post('pos', ['invoice_date' => $date ?? now()->toDateString(), 'warehouse_id' => $wh->id,
            'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => $amount, 'account_id' => Account::where('system_key', 'cash_lyd.branch.'.$wh->branch_id)->first()->id]]], $this->admin);
        $inv = $sell($this->w1, [['item_id' => $this->phone->id, 'qty' => 2], ['item_id' => $this->charger->id, 'qty' => 4]], '2200');
        $sell($w2, [['item_id' => $this->charger->id, 'qty' => 5]], '250');
        // مرتجع شاحن واحد من الفرع الأول
        app(SalesReturnService::class)->post(['sales_invoice_id' => $inv->id, 'return_date' => now()->toDateString(), 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id,
            'lines' => [['invoice_line_id' => $inv->lines->firstWhere('item_id', $this->charger->id)->id, 'qty' => 1]]], $this->admin);

        // الأرباح حسب الصنف: هاتفان 2000 − 1600 = 400، شواحن (4−1+5)=8 × 50 − 8×20 = 240
        $r = $this->get(route('reports.profit', ['period' => 'month']))->assertOk()->assertSee('سامسونج A15');
        $list = $r->viewData('list');
        $this->assertSame(400000, $list->firstWhere('item.id', $this->phone->id)['profit']);
        $ch = $list->firstWhere('item.id', $this->charger->id);
        $this->assertSame(8, $ch['net_qty']);
        $this->assertSame(1, $ch['ret_qty']);
        $this->assertSame(240000, $ch['profit']);
        $this->assertSame(640000, $r->viewData('totals')['profit']);
        // حسب القسم
        $cats = $this->get(route('reports.profit', ['by' => 'category']))->assertOk()->viewData('list');
        $this->assertSame(240000, $cats->firstWhere('category_id', $this->acc->id)['profit']);
        // مستودع الفرع الثاني فقط
        $only2 = $this->get(route('reports.profit', ['warehouse_ids' => [$w2->id]]))->viewData('list');
        $this->assertCount(1, $only2);
        $this->assertSame(5, $only2->first()['net_qty']);
        // قسم الهواتف فقط
        $this->assertCount(1, $this->get(route('reports.profit', ['category_id' => $this->phones->id]))->viewData('list'));
        // الشهر الماضي: لا شيء، والسنة الماضية كذلك
        $this->assertCount(0, $this->get(route('reports.profit', ['period' => 'last_month']))->viewData('list'));
        $this->assertCount(0, $this->get(route('reports.profit', ['period' => 'last_year']))->viewData('list'));
        $this->assertCount(2, $this->get(route('reports.profit', ['period' => 'today']))->viewData('list'));
        $this->get(route('reports.profit', ['period' => 'week', 'export' => 'xlsx']))->assertOk();

        // مبيعات الأصناف: الرصيد الحالي حسب المستودعات المختارة
        $s = $this->get(route('reports.item-sales', ['period' => 'year', 'warehouse_ids' => [$this->w1->id]]))->assertOk();
        $row = $s->viewData('rows')->firstWhere('item.id', $this->charger->id);
        $this->assertSame(3, $row['net_qty']);
        $this->assertSame(17, $s->viewData('stock')[$this->charger->id]); // 20 − 4 + 1
        $this->get(route('reports.item-sales', ['q' => 'شاحن']))->assertOk()->assertDontSee('سامسونج A15');
        $this->get(route('reports.sales', ['period' => 'last_month']))->assertOk();
        // تقرير المبيعات ولوحة اليوم تشمل فواتير اليوم الأخير من الفترة (التاريخ مخزن بوقت 00:00:00)
        $this->assertSame(2, $this->get(route('reports.sales'))->viewData('summary')['count']);
        $cards = collect($this->get(route('dashboard', ['period' => 'today']))->assertOk()->viewData('cards'));
        $this->assertEqualsWithDelta(2450.0, (float) $cards->firstWhere('key', 'sales')['value'], 0.001);

        // بدون صلاحية التكلفة: تقرير الأرباح ممنوع، ومبيعات الأصناف بلا ربح
        $role = Role::create(['key' => 'rep', 'name' => 'تقارير']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('key', ['reports.sales'])->pluck('id'));
        $u = User::create(['name' => 'ت', 'username' => 'rep', 'password' => 'x', 'role_id' => $role->id, 'branch_id' => $this->w1->branch_id]);
        $this->actingAs($u)->get(route('reports.profit'))->assertForbidden();
        $this->actingAs($u)->get(route('reports.item-sales'))->assertOk()->assertDontSee('الربح');
    }

    public function test_opening_import_attaches_barcodes_and_warranty_to_existing_items(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ([
            ['كود الصنف', 'اسم الصنف', 'الباركود', 'الكمية', 'تكلفة الوحدة', 'الضمان بالأشهر (اختياري)'],
            ['C1', '', 6291041500213, 5, 20, ''],          // موجود بالكود بلا باركود ← يُضاف باركود (رقم طويل من الإكسل)
            ['P1', '', '8806095300001', 1, 800, 6],         // الهاتف: باركود + ضمان 6 أشهر
            ['', 'كفر جديد', '4000000000017', 3, 5, ''],    // صنف جديد بباركوده
        ] as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();
        $file = new UploadedFile($path, 'open.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $r = $this->post(route('stock-import.preview'), ['file' => $file, 'warehouse_id' => $this->w1->id, 'doc_date' => now()->toDateString(), 'create_items' => 1])->assertOk();
        $this->assertSame(0, $r->viewData('p')['errors']);
        $this->post(route('stock-import.store'), ['token' => $r->viewData('token')])->assertRedirect();
        $this->assertSame('6291041500213', $this->charger->fresh()->barcode);
        $this->assertSame('8806095300001', $this->phone->fresh()->barcode);
        $this->assertSame(6, $this->phone->fresh()->warranty_period);
        $this->assertSame('كفر جديد', Item::findByBarcode('4000000000017')?->name);
        // البحث بالباركود في نقطة البيع يجد الصنف
        $this->getJson(route('items.search', ['q' => '6291041500213', 'warehouse_id' => $this->w1->id]))->assertOk()->assertJsonPath('0.id', $this->charger->id);

        // باركود مسجل لصنف آخر = خطأ
        $path2 = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($path2);
        $w->addRow(Row::fromValues(['كود الصنف', 'الباركود', 'الكمية', 'تكلفة الوحدة']));
        $w->addRow(Row::fromValues(['C1', '8806095300001', 1, 20]));
        $w->close();
        $r2 = $this->post(route('stock-import.preview'), ['file' => new UploadedFile($path2, 'b.xlsx', null, null, true), 'warehouse_id' => $this->w1->id, 'doc_date' => now()->toDateString()])->assertOk();
        $this->assertSame(1, $r2->viewData('p')['errors']);
        $this->assertIntegrity();
    }
}
