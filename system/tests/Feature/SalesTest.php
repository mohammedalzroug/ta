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
use App\Services\Purchasing\PurchaseReturnService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Sales\CustomerReceiptService;
use App\Services\Sales\CustomerService;
use App\Services\Sales\SalesReturnService;
use App\Services\Sales\SalesService;
use App\Models\Customer;
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\SupplierService;
use App\Services\Purchasing\TreasuryService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTest extends TestCase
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

    private function stock(int $phones = 10, int $cases = 50): void
    {
        $this->fundCash(100000);
        app(PurchaseService::class)->postLocal(['invoice_date' => now()->subDays(20)->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => $phones, 'unit_price' => '1000'], ['item_id' => $this->case->id, 'qty' => $cases, 'unit_price' => '5']]], $this->admin);
    }

    private function customer(array $extra = []): Customer
    {
        return app(CustomerService::class)->create($extra + ['name' => 'أحمد', 'phone' => '0913333333', 'payment_days' => 30]);
    }

    private function sell(array $data, string $kind = 'pos')
    {
        return app(SalesService::class)->post($kind, $data + ['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id], $this->admin);
    }

    public function test_pos_sale_with_multi_payment_and_discount(): void
    {
        $this->stock();
        $c = $this->customer();
        // 1500 + 2×20 = 1540، خصم 40 = 1500: 400 نقداً + 300 بطاقة + 800 آجل
        $inv = $this->sell(['customer_id' => $c->id, 'discount' => '40', 'lines' => [['item_id' => $this->phone->id, 'qty' => 1], ['item_id' => $this->case->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => '400', 'account_id' => $this->cash()->id], ['method' => 'card', 'amount' => '300'], ['method' => 'credit', 'amount' => '800']]]);

        $this->assertSame('PS-'.now()->format('Y').'-00001', $inv->number);
        $this->assertSame('1500.000', $inv->total);
        $this->assertSame('1010.000', $inv->cost_total);
        $this->assertSame('1540.000', $this->bal('sales_retail'));
        $this->assertSame('-40.000', $this->bal('sales_discount')); // حساب مقابل للإيراد
        $this->assertSame('300.000', $this->bal('card_clearing'));
        $this->assertSame('1010.000', $this->bal('cogs'));
        $this->assertSame('800.000', app(CustomerService::class)->balance($c)['amount']);
        $this->assertSame(9, StockBalance::where('item_id', $this->phone->id)->value('qty'));
        $this->assertSame(now()->addDays(30)->toDateString(), $inv->due_date->toDateString());
        $m = StockMovement::where('type', 'sale')->where('item_id', $this->phone->id)->first();
        $this->assertSame('أحمد', $m->party_name);
        // الخصم موزع على الأسطر حسب قيمتها
        $this->assertSame(1500000, $inv->lines->sum(fn ($l) => \App\Support\Money::toMinor($l->net_total)));
        $this->assertSame('1461.039', $inv->lines->firstWhere('item_id', $this->phone->id)->net_total);
    }

    public function test_sale_rules_payments_credit_limit_and_stock(): void
    {
        $this->stock(2);
        $c = $this->customer(['credit_limit' => '1000']);
        $cases = [
            [['lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => '100', 'account_id' => $this->cash()->id]]], 'لا يساوي'],
            [['lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'credit', 'amount' => '1500']]], 'يتطلب اختيار العميل'],
            [['customer_id' => $c->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'credit', 'amount' => '1500']]], 'سقف'],
            [['lines' => [['item_id' => $this->phone->id, 'qty' => 3]], 'payments' => [['method' => 'card', 'amount' => '4500']]], 'لا يكفي'],
        ];
        $cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'branch_id' => $this->w1->branch_id, 'role_id' => Role::where('key', 'cashier')->value('id')]);
        foreach ($cases as [$data, $msg]) {
            try {
                app(SalesService::class)->post('pos', $data + ['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id], $cashier);
                $this->fail($msg);
            } catch (AccountingException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        // الكاشير لا يغيّر السعر: يُستخدم سعر البيع
        $inv = app(SalesService::class)->post('pos', ['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 1, 'unit_price' => '1']], 'payments' => [['method' => 'card', 'amount' => '20']]], $cashier);
        $this->assertSame('20.000', $inv->total);
        // المدير يتجاوز السقف
        $this->sell(['customer_id' => $c->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'credit', 'amount' => '1500']]]);
        $this->assertSame('1500.000', app(CustomerService::class)->balance($c)['amount']);
    }

    public function test_wholesale_in_usd_on_credit_then_receipt_with_fx_difference(): void
    {
        $this->stock();
        $c = $this->customer(['name' => 'Tripoli Mobile', 'currency_code' => 'USD']);
        $inv = $this->sell(['customer_id' => $c->id, 'currency_code' => 'USD', 'fx_rate' => '7.0', 'lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'unit_price' => '180']],
            'payments' => [['method' => 'credit', 'amount' => '360']]], 'wholesale');
        $this->assertSame('WS-'.now()->format('Y').'-00001', $inv->number);
        $this->assertSame('2520.000', $inv->total_base);
        $this->assertSame('2520.000', $this->bal('sales_wholesale'));
        $this->assertSame(['amount' => '360.000', 'base' => '2520.000'], app(CustomerService::class)->balance($c));

        // قبض 360$ بسعر 7.2 ← ربح فروقات 72
        app(CustomerReceiptService::class)->receive(['receipt_date' => $this->today, 'customer_id' => $c->id, 'account_id' => Account::bySystemKey('usd_safe')->id,
            'amount' => '360', 'fx_rate' => '7.2'], $this->admin);
        $this->assertSame(['amount' => '0.000', 'base' => '0.000'], app(CustomerService::class)->balance($c));
        $this->assertSame('72.000', $this->bal('fx_differences'));
        $safe = app(TreasuryService::class)->balance(Account::bySystemKey('usd_safe'));
        $this->assertSame([360000, 2592000], [$safe['fx'], $safe['base']]);
    }

    public function test_sales_return_from_invoice_uses_original_cost_and_net_price(): void
    {
        $this->stock();
        $c = $this->customer();
        $inv = $this->sell(['customer_id' => $c->id, 'discount' => '150', 'lines' => [['item_id' => $this->phone->id, 'qty' => 2]],
            'payments' => [['method' => 'credit', 'amount' => '2850']]]);
        $line = $inv->lines[0];
        $svc = app(SalesReturnService::class);
        $ret = $svc->post(['sales_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'credit',
            'lines' => [['invoice_line_id' => $line->id, 'qty' => 1]]], $this->admin);
        $this->assertSame('1425.000', $ret->total);       // صافي بعد الخصم
        $this->assertSame('1000.000', $ret->cost_total);
        $this->assertSame('1425.000', app(CustomerService::class)->balance($c)['amount']);
        $this->assertSame('-1425.000', $this->bal('sales_returns'));
        $this->assertSame('1000.000', $this->bal('cogs'));
        $this->assertSame(9, StockBalance::where('item_id', $this->phone->id)->value('qty'));
        try {
            $svc->post(['sales_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'credit', 'lines' => [['invoice_line_id' => $line->id, 'qty' => 2]]], $this->admin);
            $this->fail('أكثر من المتبقي');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('1', $e->getMessage());
        }
    }

    public function test_free_sales_return_without_invoice_cash_or_credit(): void
    {
        $this->stock();
        $svc = app(SalesReturnService::class);
        // بدون فاتورة وبدون عميل: رد نقدي، التكلفة بمتوسط المخزون الحالي
        $ret = $svc->post(['return_date' => $this->today, 'warehouse_id' => $this->w1->id, 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id,
            'customer_name' => 'زبون', 'lines' => [['item_id' => $this->case->id, 'qty' => 3, 'unit_price' => '18']]], $this->admin);
        $this->assertSame('54.000', $ret->total);
        $this->assertSame('15.000', $ret->cost_total);
        $this->assertSame(53, StockBalance::where('item_id', $this->case->id)->value('qty'));
        $this->assertSame('89696.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id)); // 100000 - 10250 - 54
    }

    public function test_free_purchase_return_without_invoice(): void
    {
        $this->stock();
        $svc = app(PurchaseReturnService::class);
        try {
            $svc->post(['return_date' => $this->today, 'warehouse_id' => $this->w1->id, 'refund_type' => 'supplier', 'lines' => [['item_id' => $this->case->id, 'qty' => 1, 'unit_price' => '5']]], $this->admin);
            $this->fail('بدون مورد');
        } catch (AccountingException) {
        }
        $ret = $svc->post(['return_date' => $this->today, 'warehouse_id' => $this->w1->id, 'supplier_id' => $this->local->id, 'refund_type' => 'supplier',
            'lines' => [['item_id' => $this->case->id, 'qty' => 10, 'unit_price' => '4.5']]], $this->admin);
        $this->assertSame('45.000', $ret->total);
        $this->assertSame('5.000', $ret->diff);
        $this->assertSame('-45.000', app(SupplierService::class)->balance($this->local)['amount']);
        // مورد بالدولار: بسعر اليوم
        $ret = $svc->post(['return_date' => $this->today, 'warehouse_id' => $this->w1->id, 'supplier_id' => $this->foreign->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1, 'unit_price' => '140']]], $this->admin);
        $this->assertSame('1008.000', $ret->total_base); // 140 × 7.2
        $this->assertSame('-8.000', $ret->diff);
    }
}
