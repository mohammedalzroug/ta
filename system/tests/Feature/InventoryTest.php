<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\FiscalYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockDocument;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockDocumentService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private StockDocumentService $docs;

    private Warehouse $w1;

    private Warehouse $w1b;

    private Warehouse $w2;

    private Item $phone;

    private Item $charger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->docs = app(StockDocumentService::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        $b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        foreach ([$b1, $b2] as $b) {
            app(AccountService::class)->ensureBranchAccounts($b);
        }
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->w2 = Warehouse::ensureDefaultFor($b2);
        $this->w1b = Warehouse::create(['code' => 'W1B', 'name' => 'مخزن خلفي', 'branch_id' => $b1->id]);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1500]);
        $this->charger = Item::create(['code' => 'P2', 'name' => 'شاحن', 'category_id' => $cat->id, 'sale_price' => 50]);
    }

    private function opening(Warehouse $wh, array $lines): StockDocument
    {
        return $this->docs->postOpening(['doc_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'lines' => $lines]);
    }

    private function bal(Item $item, Warehouse $wh): StockBalance
    {
        return StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->first();
    }

    private function glInventory(int $branchId): string
    {
        return app(LedgerService::class)->balance(Account::bySystemKey("inventory.branch.{$branchId}"));
    }

    public function test_opening_stock_posts_journal_against_opening_balances(): void
    {
        \App\Models\Setting::put('opening_counter', 'opening_balances'); // الخيار البديل في الإعدادات (الافتراضي رأس المال)
        $doc = $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 3, 'unit_cost' => '1000.5']]);

        $this->assertSame('3001.500', $doc->total_cost);
        $this->assertSame(3, $this->bal($this->phone, $this->w1)->qty);
        $this->assertSame('3001.500', $this->glInventory($this->w1->branch_id));
        $this->assertSame('3001.500', app(LedgerService::class)->balance(Account::bySystemKey('opening_balances')));
        $this->assertSame('0.000', app(LedgerService::class)->balance(Account::bySystemKey('capital')));
        $this->assertSame('1000.500', $this->phone->fresh()->last_cost);
        \App\Models\Setting::put('opening_counter', 'capital');
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 1, 'unit_cost' => '500']]);
        $this->assertSame('500.000', app(LedgerService::class)->balance(Account::bySystemKey('capital')));
    }

    public function test_average_and_fifo_costs_are_tracked_in_parallel(): void
    {
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '100']]);
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '130']]);

        $costs = app(InventoryService::class)->issue($this->phone, $this->w1, 15, now()->toDateString(), 'sale', 'test', 1);

        $this->assertSame(Money::toMinor('1725'), $costs['avg']);   // 15 × 115
        $this->assertSame(Money::toMinor('1650'), $costs['fifo']);  // 10×100 + 5×130
        $b = $this->bal($this->phone, $this->w1);
        $this->assertSame(5, $b->qty);
        $this->assertSame('575.000', $b->avg_value);
        $this->assertSame('650.000', $b->fifo_value);
    }

    public function test_issuing_everything_leaves_zero_value_without_rounding_residue(): void
    {
        $this->opening($this->w1, [['item_id' => $this->charger->id, 'qty' => 3, 'unit_cost' => '10']]);
        $this->opening($this->w1, [['item_id' => $this->charger->id, 'qty' => 3, 'unit_cost' => '11.111']]);
        $svc = app(InventoryService::class);
        $svc->issue($this->charger, $this->w1, 1, now()->toDateString(), 'sale', 't', 1);
        $svc->issue($this->charger, $this->w1, 2, now()->toDateString(), 'sale', 't', 1);
        $svc->issue($this->charger, $this->w1, 3, now()->toDateString(), 'sale', 't', 1);

        $b = $this->bal($this->charger, $this->w1);
        $this->assertSame(0, $b->qty);
        $this->assertSame('0.000', $b->avg_value);
        $this->assertSame('0.000', $b->fifo_value);
    }

    public function test_adjustment_surplus_to_other_revenue_and_shortage_to_expense(): void
    {
        $this->opening($this->w1, [
            ['item_id' => $this->phone->id, 'qty' => 5, 'unit_cost' => '1000'],
            ['item_id' => $this->charger->id, 'qty' => 10, 'unit_cost' => '20'],
        ]);
        $doc = $this->docs->postAdjustment(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [
            ['item_id' => $this->phone->id, 'counted_qty' => 4],     // عجز 1 × 1000
            ['item_id' => $this->charger->id, 'counted_qty' => 12],  // فائض 2 × 20
        ]]);

        $this->assertSame('40.000', $doc->surplus_cost);
        $this->assertSame('1000.000', $doc->shortage_cost);
        $ledger = app(LedgerService::class);
        $this->assertSame('40.000', $ledger->balance(Account::bySystemKey('rev_inventory_surplus')));
        $this->assertSame('1000.000', $ledger->balance(Account::bySystemKey('exp_inventory_shortage')));
        $this->assertSame('4240.000', $this->glInventory($this->w1->branch_id));
        $this->assertSame(-1, $doc->lines->firstWhere('item_id', $this->phone->id)->qty);
        $this->assertSame(5, $doc->lines->firstWhere('item_id', $this->phone->id)->system_qty);
    }

    public function test_transfer_between_branches_moves_cost_and_posts_journal(): void
    {
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '100']]);
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '130']]);

        $doc = $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w2->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 12]]]);

        // السياسة الافتراضية: المتوسط → 12 × 115
        $this->assertSame('1380.000', $doc->total_cost);
        $this->assertNotNull($doc->journal_entry_id);
        $this->assertSame('1380.000', $this->glInventory($this->w2->branch_id));
        $this->assertSame('920.000', $this->glInventory($this->w1->branch_id));

        // طبقات FIFO تنتقل بتكلفتها الأصلية: 10×100 + 2×130
        $this->assertSame('1260.000', $this->bal($this->phone, $this->w2)->fifo_value);
        $this->assertSame('1380.000', $this->bal($this->phone, $this->w2)->avg_value);
    }

    public function test_transfer_uses_fifo_when_year_policy_is_fifo(): void
    {
        FiscalYear::current()->update(['valuation_method' => 'fifo']);
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '100']]);
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '130']]);
        $doc = $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w2->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 12]]]);

        $this->assertSame('1260.000', $doc->total_cost);
        $this->assertSame('1260.000', $this->glInventory($this->w2->branch_id));
    }

    public function test_transfer_inside_same_branch_has_no_journal(): void
    {
        $this->opening($this->w1, [['item_id' => $this->charger->id, 'qty' => 10, 'unit_cost' => '20']]);
        $doc = $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w1b->id,
            'lines' => [['item_id' => $this->charger->id, 'qty' => 4]]]);

        $this->assertNull($doc->journal_entry_id);
        $this->assertSame(4, $this->bal($this->charger, $this->w1b)->qty);
        $this->assertSame('200.000', $this->glInventory($this->w1->branch_id));
    }

    public function test_insufficient_stock_rolls_back_whole_document(): void
    {
        $this->opening($this->w1, [['item_id' => $this->charger->id, 'qty' => 2, 'unit_cost' => '20']]);
        $before = StockDocument::count();
        try {
            $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w2->id,
                'lines' => [['item_id' => $this->charger->id, 'qty' => 1], ['item_id' => $this->phone->id, 'qty' => 1]]]);
            $this->fail('expected exception');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('لا يكفي', $e->getMessage());
        }
        $this->assertSame($before, StockDocument::count());
        $this->assertSame(2, $this->bal($this->charger, $this->w1)->qty);
    }

    public function test_duplicate_items_and_bad_quantities_rejected(): void
    {
        try {
            $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 1, 'unit_cost' => '1'], ['item_id' => $this->phone->id, 'qty' => 1, 'unit_cost' => '1']]);
            $this->fail();
        } catch (AccountingException $e) {
            $this->assertStringContainsString('مكرر', $e->getMessage());
        }
        $this->expectExceptionMessage('عدداً صحيحاً');
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => '1.5', 'unit_cost' => '1']]);
    }

    public function test_stock_value_matches_general_ledger_after_mixed_operations(): void
    {
        $this->opening($this->w1, [['item_id' => $this->phone->id, 'qty' => 7, 'unit_cost' => '333.333'], ['item_id' => $this->charger->id, 'qty' => 9, 'unit_cost' => '12.345']]);
        $this->opening($this->w2, [['item_id' => $this->phone->id, 'qty' => 2, 'unit_cost' => '350']]);
        $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w2->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 3], ['item_id' => $this->charger->id, 'qty' => 4]]]);
        $this->docs->postAdjustment(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w2->id, 'lines' => [
            ['item_id' => $this->phone->id, 'counted_qty' => 4], ['item_id' => $this->charger->id, 'counted_qty' => 5]]]);

        foreach ([$this->w1, $this->w2] as $wh) {
            $stock = StockBalance::where('warehouse_id', $wh->id)->get()->sum(fn ($b) => Money::toMinor($b->avg_value));
            $this->assertSame(Money::fromMinor($stock), $this->glInventory($wh->branch_id), "branch {$wh->branch_id}");
        }
    }

    public function test_item_ledger_starts_with_opening_balance_and_runs_in_order(): void
    {
        $svc = app(\App\Services\Inventory\ItemLedgerService::class);
        $this->docs->postOpening(['doc_date' => now()->subDays(10)->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '100']]]);
        $this->docs->postOpening(['doc_date' => now()->subDays(2)->toDateString(), 'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_cost' => '130']]]);
        $tr = $this->docs->postTransfer(['doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'to_warehouse_id' => $this->w2->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 4]]]);

        // مستودع الفرع الأول فقط، من 5 أيام مضت: الرصيد الافتتاحي 10 × 100
        $l = $svc->build($this->phone, [$this->w1->id], now()->subDays(5)->toDateString(), now()->toDateString());
        $this->assertSame(10, $l['opening_qty']);
        $this->assertSame('1000.000', $l['opening_value']);
        $this->assertCount(2, $l['rows']);
        $this->assertSame(10, $l['rows'][0]['in']);
        $this->assertSame(20, $l['rows'][0]['balance_qty']);
        $this->assertSame(4, $l['rows'][1]['out']);
        $this->assertSame(16, $l['closing_qty']);
        $this->assertSame('1840.000', $l['closing_value']); // 2300 - 4×115
        $this->assertSame($tr->number, $l['rows'][1]['m']->document_number);
        $this->assertStringContainsString($this->w2->name, $l['rows'][1]['m']->party_name);

        // كل المستودعات: النقل وارد وصادر ويبقى الرصيد 20
        $all = $svc->build($this->phone, [$this->w1->id, $this->w2->id], now()->subYear()->toDateString(), now()->toDateString());
        $this->assertSame(0, $all['opening_qty']);
        $this->assertSame(20, $all['closing_qty']);
        $this->assertSame(24, $all['in_qty']);
        $this->assertSame(4, $all['out_qty']);

        // آخر حركتين فقط: ما قبلها يُطوى في رصيد سابق
        $last = $svc->build($this->phone, [$this->w1->id, $this->w2->id], now()->subYear()->toDateString(), now()->toDateString(), 'average', 2);
        $this->assertTrue($last['truncated']);
        $this->assertSame(20, $last['opening_qty']);
        $this->assertCount(2, $last['rows']);
        $this->assertSame(20, $last['closing_qty']);
    }
}
