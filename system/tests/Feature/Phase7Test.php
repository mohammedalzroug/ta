<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalLine;
use App\Models\Printer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Finance\BankReconciliationService;
use App\Services\Finance\CardSettlementService;
use App\Services\Finance\FixedAssetService;
use App\Services\Finance\StatementService;
use App\Services\Finance\VoucherService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Sales\SalesService;
use App\Support\Barcode128;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase7Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $w1;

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
        $cat = ItemCategory::create(['name' => 'إكسسوارات']);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 50, 'barcode' => '111']);
        app(JournalService::class)->post(['entry_date' => now()->startOfMonth()->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => 20000], ['account' => $this->bank(), 'debit' => 10000], ['account' => 'capital', 'credit' => 30000]]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bank(): Account
    {
        return Account::where('code', '110301')->first();
    }

    private function bal($acc): string
    {
        return app(LedgerService::class)->balance($acc instanceof Account ? $acc : Account::bySystemKey($acc));
    }

    private function stock(int $qty): void
    {
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => $qty, 'unit_cost' => '10']]]);
    }

    public function test_multiple_barcodes_are_searchable_and_unique(): void
    {
        $this->put(route('items.update', $this->case), ['code' => 'P2', 'name' => 'كفر', 'category_id' => $this->case->category_id, 'barcode' => '111',
            'extra_barcodes' => "222\n333\n222", 'unit' => 'قطعة', 'sale_price' => '50', 'is_active' => 1])->assertRedirect();
        $this->assertSame(['111', '222', '333'], $this->case->fresh()->load('barcodes')->allBarcodes());
        $this->getJson(route('items.search', ['q' => '333']))->assertJsonPath('0.id', $this->case->id);
        $this->assertSame($this->case->id, Item::findByBarcode('222')->id);

        $other = Item::create(['code' => 'P3', 'name' => 'شاحن', 'category_id' => $this->case->category_id, 'sale_price' => 20]);
        $this->put(route('items.update', $other), ['code' => 'P3', 'name' => 'شاحن', 'category_id' => $other->category_id, 'barcode' => '444',
            'extra_barcodes' => '333', 'unit' => 'قطعة', 'sale_price' => '20'])->assertSessionHasErrors('extra_barcodes');
        $this->put(route('items.update', $other), ['code' => 'P3', 'name' => 'شاحن', 'category_id' => $other->category_id, 'barcode' => '222',
            'unit' => 'قطعة', 'sale_price' => '20'])->assertSessionHasErrors('extra_barcodes');
    }

    public function test_code128_and_label_printing_and_printers(): void
    {
        // "12345678" بالمجموعة C: بداية 105، 12، 34، 56، 78، التحقق، الإيقاف
        $this->assertSame([105, 12, 34, 56, 78, (105 + 12 + 34 * 2 + 56 * 3 + 78 * 4) % 103, 106], Barcode128::codes('12345678'));
        $this->assertSame(104, Barcode128::codes('P2')[0]);
        $p = Printer::create(['name' => 'ملصقات', 'type' => 'label', 'label_width' => 50, 'label_height' => 30, 'documents' => ['labels'], 'is_active' => true]);
        $this->get(route('labels.create', ['item' => $this->case->id]))->assertOk()->assertSee('P2');
        $this->post(route('labels.print'), ['items' => [['id' => $this->case->id, 'qty' => 3]], 'printer_id' => $p->id, 'show_price' => 1, 'show_name' => 1])
            ->assertOk()->assertSee('size: 50mm 30mm', false)->assertSee('3 ملصق');
        Printer::create(['name' => 'كاشير', 'type' => 'receipt58', 'documents' => ['receipt'], 'branch_id' => $this->w1->branch_id, 'is_active' => true]);
        $this->assertSame(58, Printer::for('receipt', $this->w1->branch_id)->paperWidth());
        $this->assertNull(Printer::for('receipt', 999));
        $this->get(route('printers.index'))->assertOk();
    }

    public function test_card_settlement_and_transfer_to_bank(): void
    {
        $this->stock(10);
        Setting::put('card_fee_rate', '1.5');
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 4, 'unit_price' => '50']],
            'payments' => [['method' => 'card', 'amount' => '200']]], $this->admin);
        $svc = app(CardSettlementService::class);
        $p = $svc->preview(now()->toDateString());
        $this->assertSame('200.000', $p['day']);
        $this->assertSame('200.000', $p['open']);
        try {
            $svc->post(['settle_date' => now()->toDateString(), 'gross' => '250'], $this->admin);
            $this->fail('over');
        } catch (AccountingException) {
        }
        $s = $svc->post(['settle_date' => now()->toDateString(), 'gross' => '200'], $this->admin);
        $this->assertSame('3.000', $s->fee);
        $this->assertSame('197.000', $s->net);
        $this->assertSame('0.000', $this->bal('card_clearing'));
        $this->assertSame('3.000', $this->bal('exp_card_fees'));
        $this->assertSame('197.000', $this->bal('card_processor'));
        $this->assertSame('0.000', $svc->preview(now()->toDateString())['open']);

        $vs = app(VoucherService::class);
        $proc = Account::bySystemKey('card_processor');
        try {
            $vs->post(['type' => 'transfer', 'voucher_date' => now()->toDateString(), 'money_account_id' => $proc->id, 'counter_account_id' => $this->bank()->id, 'amount' => '200'], $this->admin);
            $this->fail('over processor');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('197', $e->getMessage());
        }
        $vs->post(['type' => 'transfer', 'voucher_date' => now()->toDateString(), 'money_account_id' => $proc->id, 'counter_account_id' => $this->bank()->id, 'amount' => '197'], $this->admin);
        $this->assertSame('0.000', $this->bal('card_processor'));
        $this->assertSame('10197.000', $this->bal($this->bank()));
        $this->get(route('card-settlements.index'))->assertOk();
    }

    public function test_fixed_assets_depreciation_and_statements(): void
    {
        $svc = app(FixedAssetService::class);
        $this->assertSame(5, AssetCategory::count());
        $furn = AssetCategory::where('name', 'الأثاث والديكورات')->first(); // 10%
        $start = now()->startOfMonth();
        $a = $svc->register(['name' => 'واجهة عرض', 'asset_category_id' => $furn->id, 'acquired_at' => $start->toDateString(), 'cost' => '3650', 'salvage' => '0',
            'funding' => 'cash', 'money_account_id' => $this->cash()->id], $this->admin);
        $this->assertSame('3650.000', $this->bal($furn->assetAccount));
        $this->assertSame('16350.000', $this->bal($this->cash()));
        $b = $svc->register(['name' => 'جهاز قديم', 'asset_category_id' => $furn->id, 'acquired_at' => $start->copy()->subYears(2)->toDateString(), 'cost' => '1000',
            'funding' => 'opening', 'entry_date' => $start->toDateString(), 'opening_accumulated' => '950'], $this->admin);
        $this->assertSame('950.000', $b->accumulated);

        // 10 أيام: 3650 × 10% × 10 / 365 = 10 ؛ والقديم 1000 × 10% × 9 / 365 = 2.466
        $to = $start->copy()->addDays(9)->toDateString();
        $rows = $svc->preview($to);
        $this->assertSame(10000, collect($rows)->firstWhere('asset.id', $a->id)['amount']);
        $run = $svc->run($to, $this->admin);
        $this->assertSame('12.466', $run->total);
        $this->assertSame('12.466', $this->bal('exp_depreciation'));
        $this->assertSame('962.466', ltrim($this->bal($furn->accumAccount), '-'));
        $this->assertSame([], $svc->preview($to));

        $inc = app(StatementService::class)->income($start->toDateString(), $to);
        $this->assertSame(-12466, $inc['net']);
        $this->assertTrue(app(StatementService::class)->balanceSheet($to)['balanced']);

        // الإلغاء يعيد الأصول
        $svc->cancelLast($run, $this->admin);
        $this->assertSame('0.000', $this->bal('exp_depreciation'));
        $this->assertSame('0.000', $a->fresh()->accumulated);
        $this->assertNull($a->fresh()->depreciated_to);
        $this->assertSame('950.000', $b->fresh()->accumulated);

        // لا يتجاوز القيمة القابلة للإهلاك
        $svc->run($start->copy()->addYears(20)->toDateString() > now()->endOfYear()->toDateString() ? now()->endOfYear()->toDateString() : $to, $this->admin);
        $this->assertLessThanOrEqual(1000, (float) $b->fresh()->accumulated);
        $this->get(route('depreciation.index'))->assertOk();
        $this->get(route('assets.index'))->assertOk()->assertSee('واجهة عرض');
        $this->get(route('asset-categories.index'))->assertOk();
    }

    public function test_bank_reconciliation(): void
    {
        $vs = app(VoucherService::class);
        $vs->post(['type' => 'transfer', 'voucher_date' => now()->toDateString(), 'money_account_id' => $this->cash()->id, 'counter_account_id' => $this->bank()->id, 'amount' => '500'], $this->admin);
        $vs->post(['type' => 'payment', 'voucher_date' => now()->toDateString(), 'money_account_id' => $this->bank()->id, 'counter_account_id' => Account::bySystemKey('exp_rent')->id, 'amount' => '300'], $this->admin);
        $svc = app(BankReconciliationService::class);
        // الكشف: 10000 + 500 − 25 عمولة مصرف (الإيجار لم يُصرف بعد)
        $rec = $svc->start(['account_id' => $this->bank()->id, 'statement_date' => now()->toDateString(), 'statement_balance' => '10475'], $this->admin);
        $lines = $svc->lines($rec);
        $this->assertCount(3, $lines);
        $svc->mark($rec, $lines->filter(fn ($l) => (float) $l->debit > 0)->pluck('id')->all());
        $t = $svc->totals($rec);
        $this->assertSame(10500000, $t['cleared']);
        $this->assertSame(-25000, $t['difference']);
        try {
            $svc->complete($rec, $this->admin);
            $this->fail('diff');
        } catch (AccountingException) {
        }
        $fee = app(JournalService::class)->post(['entry_date' => now()->toDateString(), 'description' => 'عمولة مصرف', 'lines' => [
            ['account' => 'exp_misc', 'debit' => 25], ['account' => $this->bank(), 'credit' => 25]]]);
        $ids = $svc->lines($rec)->filter(fn ($l) => $l->bank_reconciliation_id === $rec->id || $l->journal_entry_id === $fee->id)->pluck('id')->all();
        $svc->mark($rec, $ids);
        $svc->complete($rec, $this->admin);
        $this->assertSame('done', $rec->fresh()->status);
        $this->assertSame('10175.000', $rec->fresh()->book_balance);
        // الإيجار غير المطابق يظهر في المطابقة القادمة
        $next = $svc->start(['account_id' => $this->bank()->id, 'statement_date' => now()->addDay()->toDateString(), 'statement_balance' => '10175'], $this->admin);
        $this->assertCount(1, $svc->lines($next));
        $this->assertSame(10475000, $svc->totals($next)['cleared']);
        $this->get(route('bank-recs.show', $next))->assertOk();
        $this->get(route('bank-recs.index'))->assertOk();
    }

    public function test_price_update_by_exchange_rate(): void
    {
        $phones = ItemCategory::create(['name' => 'هواتف جديدة']);
        $p1 = Item::create(['code' => 'H1', 'name' => 'هاتف أ', 'category_id' => $phones->id, 'sale_price' => 1000, 'wholesale_price' => 950, 'price_rate' => 5]);
        $p2 = Item::create(['code' => 'H2', 'name' => 'هاتف ب', 'category_id' => $phones->id, 'sale_price' => 500]);
        $svc = app(\App\Services\Inventory\PriceUpdateService::class);
        // 1000 × 6 / 5 = 1200 ؛ والثاني بالسعر الافتراضي 5 → 600 ؛ الكفر (قسم آخر) لا يتغير
        $rows = $svc->preview([$phones->id], false, '6', '5', 5);
        $this->assertCount(2, $rows);
        $this->assertSame('1200.000', $rows->firstWhere('item.id', $p1->id)['new_sale']);
        $this->assertSame('1140.000', $rows->firstWhere('item.id', $p1->id)['new_wholesale']);
        $this->assertSame('600.000', $rows->firstWhere('item.id', $p2->id)['new_sale']);
        $this->assertCount(0, $svc->preview([$phones->id], true, '6', '5', 5)); // لم تُشترَ باستيراد
        // التقريب لأقرب 5: 1000 × 5.43 / 5 = 1086 → 1085
        $this->assertSame('1085.000', $svc->preview([$phones->id], false, '5.43', null, 5)->first()['new_sale']);
        $r = $svc->apply([$p1->id], [$phones->id], false, '6', '5', 5);
        $this->assertSame(['items' => 1, 'revaluation' => 0], $r);
        $this->assertSame('1200.000', $p1->fresh()->sale_price);
        $this->assertSame('6.0000', $p1->fresh()->price_rate);
        $this->assertSame('500.000', $p2->fresh()->sale_price);
        $this->assertSame('50.000', $this->case->fresh()->sale_price);
        $this->get(route('prices.index', ['rate' => 6, 'categories' => [$phones->id], 'fallback' => 5]))->assertOk()->assertSee('H1');
    }

    public function test_price_update_keeps_profit_amount(): void
    {
        $phones = ItemCategory::create(['name' => 'هواتف']);
        // تكلفة 1000 وبيع 1100 (ربح 100) والدولار 10
        $ph = Item::create(['code' => 'K1', 'name' => 'هاتف ك', 'category_id' => $phones->id, 'sale_price' => 1100, 'wholesale_price' => 1050, 'price_rate' => 10]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $ph->id, 'qty' => 2, 'unit_cost' => '1000']]]);
        // بدون رصيد ولا تكلفة: يُستعمل ثبات النسبة
        $nc = Item::create(['code' => 'K2', 'name' => 'هاتف بلا تكلفة', 'category_id' => $phones->id, 'sale_price' => 500, 'price_rate' => 10]);
        $svc = app(\App\Services\Inventory\PriceUpdateService::class);
        // الدولار 11 (+10%): النسبة ← 1210 ، المبلغ ← 1200 والربح يبقى 100
        $this->assertSame('1210.000', $svc->preview([$phones->id], false, '11', null, 0)->firstWhere('item.id', $ph->id)['new_sale']);
        $rows = $svc->preview([$phones->id], false, '11', null, 0, 'amount');
        $row = $rows->firstWhere('item.id', $ph->id);
        $this->assertSame('1200.000', $row['new_sale']);
        $this->assertSame('1150.000', $row['new_wholesale']);
        $this->assertEqualsWithDelta(1100, $row['new_unit_cost'], 0.001);
        $this->assertFalse($rows->firstWhere('item.id', $nc->id)['by_amount']);
        $this->assertSame('550.000', $rows->firstWhere('item.id', $nc->id)['new_sale']);
        // الشاشة والتطبيق مع إعادة تقييم التكلفة: البيع 1200 والتكلفة 1100 والربح 100
        $this->get(route('prices.index', ['rate' => 11, 'step' => 0, 'categories' => [$phones->id], 'mode' => 'amount']))->assertOk()->assertSee('ثبات مبلغ الربح');
        $this->post(route('prices.apply'), ['rate' => 11, 'step' => 0, 'categories' => [$phones->id], 'items' => [$ph->id], 'revalue' => 1, 'mode' => 'amount'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('1200.000', $ph->fresh()->sale_price);
        $this->assertSame('1100.000', app(\App\Services\Inventory\InventoryService::class)->currentUnitCost($ph, $this->w1));
        $this->assertSame('200.000', $this->bal('capital_reserve'));
        $this->assertSame('amount', \App\Models\Setting::get('price_mode')); // تُحفظ كافتراضية
        // بدون إعادة تقييم التكلفة لا تتكرر الزيادة: 11 ← 12 تضيف 100 فقط (تكلفة الاستبدال 1100 ← 1200)
        $k3 = Item::create(['code' => 'K3', 'name' => 'هاتف ل', 'category_id' => $phones->id, 'sale_price' => 1100, 'price_rate' => 10, 'cost_rate' => 10]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $k3->id, 'qty' => 1, 'unit_cost' => '1000']]]);
        $svc->apply([$k3->id], [$phones->id], false, '11', null, 0, false, $this->admin, 'amount');
        $this->assertSame('1200.000', $k3->fresh()->sale_price);
        $svc->apply([$k3->id], [$phones->id], false, '12', null, 0, false, $this->admin, 'amount');
        $this->assertSame('1300.000', $k3->fresh()->sale_price);
    }

    public function test_revalue_stock_cost_when_dollar_rises_and_falls(): void
    {
        $phones = ItemCategory::create(['name' => 'هواتف']);
        $ph = Item::create(['code' => 'H9', 'name' => 'هاتف', 'category_id' => $phones->id, 'sale_price' => 600, 'price_rate' => 10]);
        // جهازان بتكلفة 500 والدولار 10
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $ph->id, 'qty' => 2, 'unit_cost' => '500']]]);
        $inv = 'inventory.branch.'.$this->w1->branch_id;
        $this->assertSame('1000.000', $this->bal($inv));
        $svc = app(\App\Services\Inventory\PriceUpdateService::class);
        // المعاينة تعرض أثر إعادة التقييم: 1000 × 11.5 / 10 = 1150
        $row = $svc->preview([$phones->id], false, '11.5', null, 0)->first();
        $this->assertSame(2, $row['stock_qty']);
        $this->assertSame('1150.000', $row['new_stock_value']);
        // الكاشير/المستخدم بدون صلاحية القيود لا يعيد التقييم
        $cashier = User::create(['name' => 'ك', 'username' => 'c9', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->w1->branch_id]);
        try {
            $svc->apply([$ph->id], [$phones->id], false, '11.5', null, 0, true, $cashier);
            $this->fail('expected exception');
        } catch (AccountingException) {
        }
        // الدولار 11.5: السعر 690 والتكلفة 575 للوحدة، ربح إعادة تقييم 150
        $r = $svc->apply([$ph->id], [$phones->id], false, '11.5', null, 0, true, $this->admin);
        $this->assertSame(150000, $r['revaluation']);
        $this->assertSame('690.000', $ph->fresh()->sale_price);
        $this->assertSame('1150.000', $this->bal($inv));
        $this->assertSame('150.000', $this->bal('capital_reserve')); // احتياطي في حقوق الملكية وليس ربحاً
        $this->assertSame('0.000', $this->bal('inv_revaluation'));
        $this->assertSame('575.000', app(\App\Services\Inventory\InventoryService::class)->currentUnitCost($ph, $this->w1));
        // بيع جهاز بـ 690: تكلفته 575 (ليست 500)
        app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $ph->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => '690', 'account_id' => $this->cash()->id]]], $this->admin);
        $this->assertSame('575.000', $this->bal('cogs'));
        // نزول الدولار إلى 10: الجهاز المتبقي يعود 500، خسارة 75
        $r = $svc->apply([$ph->id], [$phones->id], false, '10', null, 0, true, $this->admin);
        $this->assertSame(-75000, $r['revaluation']);
        $this->assertSame('500.000', $this->bal($inv));
        $this->assertSame('75.000', $this->bal('capital_reserve')); // الاحتياطي: 150 − 75
        $this->assertSame('0.000', $this->bal('exp_inventory_fx_loss'));
        // نزول إلى 8: الانخفاض 100 يُغطّى منه 75 من الاحتياطي، والباقي 25 خسارة (تحت التكلفة الأصلية)
        $r = $svc->apply([$ph->id], [$phones->id], false, '8', null, 0, true, $this->admin);
        $this->assertSame(-100000, $r['revaluation']);
        $this->assertSame('400.000', $this->bal($inv));
        $this->assertSame('0.000', $this->bal('capital_reserve'));
        $this->assertSame('25.000', $this->bal('exp_inventory_fx_loss'));
        // عودة إلى 10: الارتفاع 100 يعكس أولاً خسارة 25، والباقي 75 للاحتياطي
        $svc->apply([$ph->id], [$phones->id], false, '10', null, 0, true, $this->admin);
        $this->assertSame('500.000', $this->bal($inv));
        $this->assertSame('0.000', $this->bal('exp_inventory_fx_loss'));
        $this->assertSame('75.000', $this->bal('capital_reserve'));
        // دفتر الصنف وفحص السلامة
        $this->assertSame(4, \App\Models\StockMovement::where('type', 'revaluation')->where('source_type', 'price_update')->where('source_id', '>', 0)->count());
        $this->get(route('items.show', $ph))->assertOk();
        $checker = app(\App\Services\Accounting\IntegrityChecker::class);
        $checker->run();
        $this->assertTrue($checker->passed(), collect($checker->run())->reject(fn ($x) => $x['ok'])->map(fn ($x) => $x['title'].': '.implode(' | ', $x['details']))->implode("\n"));
        // الشاشة: خيار إعادة التقييم يظهر للمدير
        $this->get(route('prices.index', ['rate' => 11, 'categories' => [$phones->id]]))->assertOk()->assertSee('إعادة تقييم تكلفة المخزون');
        $this->post(route('prices.apply'), ['rate' => 11, 'step' => 0, 'categories' => [$phones->id], 'items' => [$ph->id], 'revalue' => 1])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('550.000', $this->bal($inv));
    }

    public function test_cost_rate_blends_local_purchases_at_different_dollar_rates(): void
    {
        $phones = ItemCategory::create(['name' => 'هواتف']);
        $ph = Item::create(['code' => 'H8', 'name' => 'هاتف', 'category_id' => $phones->id, 'sale_price' => 600, 'price_rate' => 10]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $ph->id, 'qty' => 2, 'unit_cost' => '500']]]);
        // شراء محلي بالدينار يوم كان الدولار 11.5 (بدون سعر بيع في الفاتورة)
        \App\Models\ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => now()->toDateString(), 'rate' => '11.5000']);
        app(\App\Services\Purchasing\PurchaseService::class)->postLocal(['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'lines' => [['item_id' => $ph->id, 'qty' => 1, 'unit_price' => '575']]], $this->admin);
        // (1000 + 575) ÷ (100$ + 50$) = 10.5
        $this->assertSame('10.5000', $ph->fresh()->cost_rate);
        $this->assertSame('10.0000', $ph->fresh()->price_rate);
        // إعادة التقييم إلى 11.5: 1575 × 11.5 ÷ 10.5 = 1725 (3 × 575) — الجهاز الجديد لا يُرفع مرتين
        $r = app(\App\Services\Inventory\PriceUpdateService::class)->apply([$ph->id], [$phones->id], false, '11.5', null, 0, true, $this->admin);
        $this->assertSame(150000, $r['revaluation']);
        $this->assertSame('1725.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
        $this->assertSame('11.5000', $ph->fresh()->cost_rate);
        $this->get(route('prices.index'))->assertOk()->assertSee('رجوع');
    }

    public function test_offline_sales_sync_is_idempotent_and_failures_are_kept(): void
    {
        $this->stock(3);
        $this->getJson(route('offline.data', ['warehouse_id' => $this->w1->id]))->assertOk()->assertJsonPath('items.0.qty', 3);
        $inv = fn ($uuid, $qty) => ['uuid' => $uuid, 'saved_at' => '17/12/2026, 10:00', 'data' => ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'client_uuid' => $uuid, 'lines' => ['0' => ['item_id' => $this->case->id, 'qty' => $qty, 'unit_price' => '50']], 'payments' => ['0' => ['method' => 'cash', 'amount' => 50 * $qty, 'account_id' => $this->cash()->id]]]];
        $r = $this->postJson(route('offline.sync'), ['invoices' => [$inv('u-1', 2), $inv('u-1', 2), $inv('u-2', 5)]])->assertOk()->json('results');
        $this->assertSame(['ok', 'ok', 'failed'], array_column($r, 'status'), json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame($r[0]['number'], $r[1]['number']);
        $this->assertSame(1, \App\Models\SalesInvoice::where('client_uuid', 'u-1')->count());
        $this->assertStringContainsString('دون اتصال', \App\Models\SalesInvoice::where('client_uuid', 'u-1')->value('notes'));
        $f = \App\Models\OfflineSyncFailure::where('client_uuid', 'u-2')->first();
        $this->assertNotNull($f);
        $this->get(route('offline.index'))->assertOk();
        // بعد توفر الرصيد: إعادة المحاولة تنجح
        $this->stock(5);
        $this->post(route('offline.retry', $f))->assertSessionHasNoErrors();
        $this->assertNotNull($f->fresh()->resolved_at);
        $this->assertSame(1, \App\Models\SalesInvoice::where('client_uuid', 'u-2')->count());
        // إعادة إرسال نفس الفاتورة من النموذج العادي لا تكررها
        $before = \App\Models\SalesInvoice::count();
        \App\Models\Shift::openFor($this->admin);
        $this->post(route('sales.store', 'pos'), $inv('u-1', 2)['data'])->assertRedirect();
        $this->assertSame($before, \App\Models\SalesInvoice::count());
    }
}
