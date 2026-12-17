<?php

namespace Tests\Feature;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\LedgerService;
use App\Services\Purchasing\CurrencyExchangeService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\SupplierService;
use App\Services\Purchasing\TreasuryService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $w1;

    private Item $phone;

    private Item $case;

    private Supplier $local;

    private Supplier $foreign;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->actingAs($this->admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1500]);
        $this->case = Item::create(['code' => 'P2', 'name' => 'كفر', 'category_id' => $cat->id, 'sale_price' => 20]);
        $this->today = now()->toDateString();
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => now()->subDays(40)->toDateString(), 'rate' => '7.2000']);
        $suppliers = app(SupplierService::class);
        $this->local = $suppliers->create(['name' => 'مورد محلي', 'phone' => '0911111111', 'currency_code' => 'LYD', 'payment_days' => 30]);
        $this->foreign = $suppliers->create(['name' => 'Shenzhen Co', 'phone' => '+86100', 'currency_code' => 'USD']);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bal(string $keyOrCode): string
    {
        return app(LedgerService::class)->balance(Account::where('system_key', $keyOrCode)->orWhere('code', $keyOrCode)->first());
    }

    private function fundCash(int $amount): void
    {
        app(\App\Services\Accounting\JournalService::class)->post(['entry_date' => now()->subDays(35)->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => $amount], ['account' => 'capital', 'credit' => $amount],
        ]]);
    }

    private function buyUsd(string $usd, string $rate, int $daysAgo = 30)
    {
        return app(CurrencyExchangeService::class)->create([
            'exchange_date' => now()->subDays($daysAgo)->toDateString(), 'pay_account_id' => $this->cash()->id,
            'safe_account_id' => Account::bySystemKey('usd_safe')->id, 'usd_amount' => $usd, 'rate' => $rate, 'receive_now' => true,
        ], $this->admin);
    }

    public function test_supplier_gets_its_own_account_under_the_right_group(): void
    {
        $this->assertSame(Account::bySystemKey('local_suppliers')->id, $this->local->account->parent_id);
        $this->assertSame(Account::bySystemKey('foreign_suppliers')->id, $this->foreign->account->parent_id);
        $this->assertSame('USD', $this->foreign->account->currency_code);
        $this->assertSame('S0002', $this->foreign->code);
    }

    public function test_local_cash_purchase_enters_stock_and_pays_from_cash(): void
    {
        $this->fundCash(10000);
        $inv = app(PurchaseService::class)->postLocal(['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'unit_price' => '900', 'sale_price' => '1250']]], $this->admin);

        $this->assertSame('PL-'.now()->format('Y').'-00001', $inv->number);
        $this->assertSame('1800.000', $inv->total_cost);
        $this->assertSame('8200.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id));
        $this->assertSame('1800.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
        $this->assertSame('1250.000', $this->phone->fresh()->sale_price);
        $this->assertSame('900.000', $this->phone->fresh()->last_cost);
        $m = StockMovement::where('source_type', 'purchase_invoice')->first();
        $this->assertSame('مشتريات نقدية', $m->party_name);
        $this->assertSame($inv->number, $m->document_number);
    }

    public function test_local_credit_purchase_needs_lyd_supplier_and_sets_due_date(): void
    {
        $svc = app(PurchaseService::class);
        $base = ['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'lines' => [['item_id' => $this->case->id, 'qty' => 10, 'unit_price' => '5']]];
        try {
            $svc->postLocal($base, $this->admin);
            $this->fail('المورد إلزامي في الآجل');
        } catch (AccountingException) {
        }
        try {
            $svc->postLocal($base + ['supplier_id' => $this->foreign->id], $this->admin);
            $this->fail('مورد بالدولار لا يصلح للشراء المحلي');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('بالدولار', $e->getMessage());
        }
        $inv = $svc->postLocal($base + ['supplier_id' => $this->local->id], $this->admin);
        $this->assertSame(now()->addDays(30)->toDateString(), $inv->due_date->toDateString());
        $this->assertSame('50.000', app(SupplierService::class)->balance($this->local)['amount']);
    }

    public function test_shipping_costs_are_spread_by_quantity(): void
    {
        $this->fundCash(10000);
        // 100 قطعة، شحن 100 د.ل ← دينار لكل قطعة
        $inv = app(PurchaseService::class)->postLocal(['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'supplier_id' => $this->local->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 70, 'unit_price' => '5'], ['item_id' => $this->phone->id, 'qty' => 30, 'unit_price' => '100']],
            'costs' => [['description' => 'نقل', 'amount' => '100', 'pay_account_id' => $this->cash()->id]]], $this->admin);

        $lines = $inv->lines->keyBy('item_id');
        $this->assertSame('6.000', $lines[$this->case->id]->unit_cost);
        $this->assertSame('101.000', $lines[$this->phone->id]->unit_cost);
        $this->assertSame('3450.000', $inv->total_cost); // 350 + 3000 + 100
        $this->assertSame('3450.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
        $this->assertSame('3350.000', app(SupplierService::class)->balance($this->local)['amount']);
        $this->assertSame('9900.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id));
    }

    public function test_allocation_rounding_goes_to_last_line(): void
    {
        $this->assertSame([333, 333, 334], PurchaseService::allocateByQty([1, 1, 1], 1000));
        $this->assertSame([0, 0], PurchaseService::allocateByQty([3, 4], 0));
    }

    public function test_import_stays_in_transit_then_receives_with_costs(): void
    {
        $this->fundCash(50000);
        $this->buyUsd('1000', '7.0');
        $svc = app(PurchaseService::class);
        $inv = $svc->createImport(['invoice_date' => now()->subDays(10)->toDateString(), 'supplier_id' => $this->foreign->id, 'fx_rate' => '7.2',
            'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 150, 'unit_price' => '6'], ['item_id' => $this->case->id, 'qty' => 50, 'unit_price' => '2']]], $this->admin);

        $this->assertSame('in_transit', $inv->status);
        $this->assertSame('1000.000', $inv->subtotal);
        $this->assertSame('7200.000', $this->bal('goods_in_transit'));
        $this->assertSame(0, StockBalance::sum('qty')); // لا تدخل المخزون قبل الاستلام
        $sb = app(SupplierService::class)->balance($this->foreign);
        $this->assertSame(['amount' => '1000.000', 'base' => '7200.000'], $sb);

        // شحن 500$ من الخزنة (اشتُري بـ 7.0) + تخليص 400 د.ل نقداً = 3900 على 200 قطعة ← 19.5 للقطعة
        $svc->addCost($inv, ['cost_date' => now()->subDays(5)->toDateString(), 'description' => 'شحن جوي', 'currency_code' => 'USD', 'amount' => '500',
            'pay_account_id' => Account::bySystemKey('usd_safe')->id], $this->admin);
        $svc->addCost($inv, ['cost_date' => now()->subDays(2)->toDateString(), 'description' => 'تخليص', 'amount' => '400', 'pay_account_id' => $this->cash()->id], $this->admin);
        $this->assertSame('11100.000', $this->bal('goods_in_transit'));

        $inv = $svc->receive($inv->fresh(), ['received_date' => $this->today, 'sale_prices' => [$inv->lines->firstWhere('item_id', $this->phone->id)->id => '75']], $this->admin);
        $this->assertSame('received', $inv->status);
        $this->assertSame('0.000', $this->bal('goods_in_transit'));
        $this->assertSame('11100.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
        $lines = $inv->lines->keyBy('item_id');
        $this->assertSame('62.700', $lines[$this->phone->id]->unit_cost); // 6×7.2 + 19.5
        $this->assertSame('33.900', $lines[$this->case->id]->unit_cost);  // 2×7.2 + 19.5
        $this->assertSame('75.000', $this->phone->fresh()->sale_price);
        $this->assertSame(150, StockBalance::where('item_id', $this->phone->id)->value('qty'));

        try {
            $svc->addCost($inv, ['description' => 'متأخر', 'amount' => '10', 'pay_account_id' => $this->cash()->id], $this->admin);
            $this->fail('لا تكاليف بعد الاستلام');
        } catch (AccountingException) {
        }
    }

    public function test_usd_payment_relieves_supplier_at_invoice_rate_and_books_fx_difference(): void
    {
        $this->fundCash(50000);
        $this->buyUsd('1000', '7.0');
        app(PurchaseService::class)->createImport(['invoice_date' => now()->subDays(10)->toDateString(), 'supplier_id' => $this->foreign->id, 'fx_rate' => '7.2',
            'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 10, 'unit_price' => '100']]], $this->admin);

        $p = app(SupplierPaymentService::class)->pay(['payment_date' => $this->today, 'supplier_id' => $this->foreign->id,
            'pay_account_id' => Account::bySystemKey('usd_safe')->id, 'amount' => '600'], $this->admin);

        // من المورد 600 × 7.2 = 4320، من الخزنة 600 × 7.0 = 4200 ← ربح 120
        $this->assertSame('4320.000', $p->supplier_base);
        $this->assertSame('4200.000', $p->paid_base);
        $this->assertSame('-120.000', $p->fx_diff);
        $this->assertSame('120.000', $this->bal('fx_differences')); // ربح: رصيد دائن في حساب إيراد
        $this->assertSame(['amount' => '400.000', 'base' => '2880.000'], app(SupplierService::class)->balance($this->foreign));
        $safe = app(TreasuryService::class)->balance(Account::bySystemKey('usd_safe'));
        $this->assertSame([400000, 2800000], [$safe['fx'], $safe['base']]);

        try {
            app(SupplierPaymentService::class)->pay(['payment_date' => $this->today, 'supplier_id' => $this->foreign->id,
                'pay_account_id' => Account::bySystemKey('usd_safe')->id, 'amount' => '500'], $this->admin);
            $this->fail('رصيد الخزنة لا يكفي');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('لا يكفي', $e->getMessage());
        }
    }

    public function test_currency_purchase_two_steps_clears_intermediate_account(): void
    {
        $this->fundCash(20000);
        $ex = app(CurrencyExchangeService::class)->create(['exchange_date' => now()->subDays(3)->toDateString(), 'pay_account_id' => $this->cash()->id,
            'safe_account_id' => Account::bySystemKey('usd_safe')->id, 'usd_amount' => '1000', 'rate' => '7.15', 'exchanger' => 'صراف'], $this->admin);
        $this->assertSame('pending', $ex->status);
        $this->assertSame('7150.000', $this->bal('fx_purchase_clearing'));

        app(CurrencyExchangeService::class)->receive($ex, ['received_date' => $this->today], $this->admin);
        $this->assertSame('0.000', $this->bal('fx_purchase_clearing'));
        $this->assertSame('7.1500', app(TreasuryService::class)->averageRate(Account::bySystemKey('usd_safe')));
        $this->assertSame('12850.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id));
    }

    public function test_aging_applies_payments_to_oldest_invoices(): void
    {
        $this->fundCash(10000);
        $svc = app(PurchaseService::class);
        $line = fn ($p) => [['item_id' => $this->case->id, 'qty' => 10, 'unit_price' => $p]];
        $svc->postLocal(['invoice_date' => now()->subDays(70)->toDateString(), 'due_date' => now()->subDays(40)->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'supplier_id' => $this->local->id, 'lines' => $line('50')], $this->admin);
        $svc->postLocal(['invoice_date' => now()->subDays(10)->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'supplier_id' => $this->local->id, 'lines' => $line('30')], $this->admin);
        app(SupplierPaymentService::class)->pay(['payment_date' => now()->subDays(1)->toDateString(), 'supplier_id' => $this->local->id, 'pay_account_id' => $this->cash()->id, 'amount' => '200'], $this->admin);

        $a = app(SupplierService::class)->aging($this->local);
        $this->assertSame('300.000', $a['buckets']['61_90']); // 500 - 200
        $this->assertSame('300.000', $a['buckets']['0_30']);
        $this->assertSame('600.000', $a['total']);
        $this->assertSame('300.000', $a['overdue']);
        $this->assertCount(2, $a['open']);
    }

    public function test_supplier_opening_balance_in_usd(): void
    {
        $s = app(SupplierService::class)->create(['name' => 'Dubai', 'phone' => '+971', 'currency_code' => 'USD', 'opening_balance' => '250', 'opening_rate' => '7.0', 'opening_date' => now()->subDays(20)->toDateString()]);
        $this->assertSame(['amount' => '250.000', 'base' => '1750.000'], app(SupplierService::class)->balance($s));
        $this->assertSame('-1750.000', $this->bal('opening_balances'));
    }
}
