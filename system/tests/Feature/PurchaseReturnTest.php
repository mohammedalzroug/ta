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
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\SupplierService;
use App\Services\Purchasing\TreasuryService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReturnTest extends TestCase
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

    private function localWithShipping()
    {
        $this->fundCash(10000);

        // 70 كفر × 5 + 30 هاتف × 100 + نقل 100 ← دينار شحن لكل قطعة
        return app(PurchaseService::class)->postLocal(['invoice_date' => now()->subDays(3)->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'supplier_id' => $this->local->id,
            'lines' => [['item_id' => $this->case->id, 'qty' => 70, 'unit_price' => '5'], ['item_id' => $this->phone->id, 'qty' => 30, 'unit_price' => '100']],
            'costs' => [['description' => 'نقل', 'amount' => '100', 'pay_account_id' => $this->cash()->id]]], $this->admin);
    }

    public function test_return_to_supplier_at_purchase_price_and_shipping_share_is_a_loss(): void
    {
        $inv = $this->localWithShipping();
        $caseLine = $inv->lines->firstWhere('item_id', $this->case->id);
        $svc = app(PurchaseReturnService::class);
        $ret = $svc->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'supplier', 'lines' => [['invoice_line_id' => $caseLine->id, 'qty' => 10]]], $this->admin);

        $this->assertSame('PR-'.now()->format('Y').'-00001', $ret->number);
        $this->assertSame('50.000', $ret->total);
        $this->assertSame('60.000', $ret->cost_total);   // 10 × 6 (5 + 1 شحن)
        $this->assertSame('10.000', $ret->diff);
        $this->assertSame('3300.000', app(SupplierService::class)->balance($this->local)['amount']);
        $this->assertSame('3390.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
        $this->assertSame('10.000', $this->bal('purchase_return_diff'));
        $this->assertSame(60, StockBalance::where('item_id', $this->case->id)->value('qty'));
        $m = StockMovement::where('type', 'purchase_return')->first();
        $this->assertSame(-10, $m->qty);
        $this->assertSame('مورد محلي', $m->party_name);
        $this->assertSame($ret->number, $m->document_number);

        // لا يمكن إرجاع أكثر من المتبقي
        try {
            $svc->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'lines' => [['invoice_line_id' => $caseLine->id, 'qty' => 61]]], $this->admin);
            $this->fail('تجاوز الكمية');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('60', $e->getMessage());
        }
        $svc->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'lines' => [['invoice_line_id' => $caseLine->id, 'qty' => 60]]], $this->admin);
        $this->assertSame(0, StockBalance::where('item_id', $this->case->id)->value('qty'));
        $this->assertSame('3000.000', app(SupplierService::class)->balance($this->local)['amount']);
    }

    public function test_cash_purchase_return_refunds_to_cash(): void
    {
        $this->fundCash(10000);
        $inv = app(PurchaseService::class)->postLocal(['invoice_date' => $this->today, 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'pay_account_id' => $this->cash()->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 4, 'unit_price' => '900']]], $this->admin);
        $svc = app(PurchaseReturnService::class);
        try {
            $svc->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'supplier', 'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1]]], $this->admin);
            $this->fail('لا يوجد مورد');
        } catch (AccountingException) {
        }
        $ret = $svc->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id,
            'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1]]], $this->admin);
        $this->assertSame('0.000', $ret->diff);
        $this->assertSame('7300.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id));
        $this->assertSame('2700.000', $this->bal('inventory.branch.'.$this->w1->branch_id));
    }

    public function test_import_return_in_usd_at_invoice_rate(): void
    {
        $this->fundCash(50000);
        $svc = app(PurchaseService::class);
        $inv = $svc->createImport(['invoice_date' => now()->subDays(10)->toDateString(), 'supplier_id' => $this->foreign->id, 'fx_rate' => '7.2',
            'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 100, 'unit_price' => '6']]], $this->admin);
        $phoneLine = $inv->lines[0]->id;
        try {
            app(PurchaseReturnService::class)->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'lines' => [['invoice_line_id' => $phoneLine, 'qty' => 1]]], $this->admin);
            $this->fail('في الطريق');
        } catch (AccountingException) {
        }
        $svc->addCost($inv, ['cost_date' => now()->subDays(5)->toDateString(), 'description' => 'شحن', 'amount' => '280', 'pay_account_id' => $this->cash()->id], $this->admin);
        $inv = $svc->receive($inv->fresh(), ['received_date' => now()->subDays(1)->toDateString()], $this->admin);
        $this->assertSame('46.000', $inv->lines[0]->unit_cost); // 43.2 + 2.8

        try {
            app(PurchaseReturnService::class)->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'refund_type' => 'cash', 'refund_account_id' => $this->cash()->id, 'lines' => [['invoice_line_id' => $phoneLine, 'qty' => 1]]], $this->admin);
            $this->fail('النقدي للدينار فقط');
        } catch (AccountingException) {
        }
        $ret = app(PurchaseReturnService::class)->post(['purchase_invoice_id' => $inv->id, 'return_date' => $this->today, 'lines' => [['invoice_line_id' => $phoneLine, 'qty' => 10]]], $this->admin);
        $this->assertSame('60.000', $ret->total);
        $this->assertSame('432.000', $ret->total_base);
        $this->assertSame('460.000', $ret->cost_total);
        $this->assertSame(['amount' => '540.000', 'base' => '3888.000'], app(SupplierService::class)->balance($this->foreign));
        $this->assertSame('28.000', $this->bal('purchase_return_diff'));
    }

    public function test_cancel_in_transit_import_reverses_invoice_and_all_costs(): void
    {
        $this->fundCash(50000);
        $this->buyUsd('1000', '7.0');
        $shipper = app(SupplierService::class)->create(['name' => 'شركة شحن', 'phone' => '0922222222', 'currency_code' => 'LYD']);
        $svc = app(PurchaseService::class);
        $inv = $svc->createImport(['invoice_date' => now()->subDays(10)->toDateString(), 'supplier_id' => $this->foreign->id, 'fx_rate' => '7.2',
            'warehouse_id' => $this->w1->id, 'lines' => [['item_id' => $this->phone->id, 'qty' => 100, 'unit_price' => '6']]], $this->admin);
        $svc->addCost($inv, ['cost_date' => now()->subDays(5)->toDateString(), 'description' => 'شحن', 'currency_code' => 'USD', 'amount' => '200',
            'pay_account_id' => Account::bySystemKey('usd_safe')->id], $this->admin);
        $svc->addCost($inv, ['cost_date' => now()->subDays(4)->toDateString(), 'description' => 'نقل', 'amount' => '150', 'supplier_id' => $shipper->id], $this->admin);
        $svc->addCost($inv, ['cost_date' => now()->subDays(3)->toDateString(), 'description' => 'تخليص', 'amount' => '90', 'pay_account_id' => $this->cash()->id], $this->admin);

        try {
            $svc->cancelImport($inv->fresh(), ['cancel_date' => now()->subDays(4)->toDateString(), 'reason' => 'x'], $this->admin);
            $this->fail('قبل آخر تكلفة');
        } catch (AccountingException) {
        }
        $inv = $svc->cancelImport($inv->fresh(), ['cancel_date' => $this->today, 'reason' => 'ألغى المورد الطلبية'], $this->admin);

        $this->assertSame('cancelled', $inv->status);
        $this->assertSame('0.000', $this->bal('goods_in_transit'));
        $this->assertSame(['amount' => '0.000', 'base' => '0.000'], app(SupplierService::class)->balance($this->foreign));
        $this->assertSame('0.000', app(SupplierService::class)->balance($shipper)['amount']);
        $safe = app(TreasuryService::class)->balance(Account::bySystemKey('usd_safe'));
        $this->assertSame([1000000, 7000000], [$safe['fx'], $safe['base']]);
        $this->assertSame('43000.000', $this->bal('cash_lyd.branch.'.$this->w1->branch_id)); // 50000 - 7000 دولار
        $this->assertSame(0, StockBalance::sum('qty'));
        $this->assertSame([], app(SupplierService::class)->aging($this->foreign)['open']);
        $this->assertSame(4, \App\Models\JournalEntry::where('status', 'reversed')->count());

        foreach ([fn () => $svc->receive($inv->fresh(), ['received_date' => $this->today], $this->admin),
            fn () => $svc->cancelImport($inv->fresh(), ['cancel_date' => $this->today, 'reason' => 'x'], $this->admin)] as $call) {
            try {
                $call();
                $this->fail('ملغاة');
            } catch (AccountingException) {
            }
        }
    }
}
