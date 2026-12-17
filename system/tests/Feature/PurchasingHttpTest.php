<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CurrencyExchange;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function as(string $username): User
    {
        $u = User::where('username', $username)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    public function test_admin_opens_all_purchasing_screens(): void
    {
        $this->as('admin');
        $transit = PurchaseInvoice::where('status', 'in_transit')->first();
        $received = PurchaseInvoice::where('status', 'received')->first();
        $local = PurchaseInvoice::where('kind', 'local')->first();
        foreach (['/suppliers', '/suppliers/create', '/suppliers/'.Supplier::first()->id, '/suppliers/'.Supplier::where('currency_code', 'USD')->first()->id, '/suppliers/'.Supplier::first()->id.'/edit',
            '/purchases', '/purchases/new/local', '/purchases/new/import', "/purchases/{$transit->id}", "/purchases/{$received->id}", "/purchases/{$local->id}", "/purchases/{$transit->id}/receive",
            '/supplier-payments', '/supplier-payments/create', '/supplier-payments/create?supplier_id='.Supplier::first()->id, '/supplier-payments/'.SupplierPayment::first()->id,
            '/currency', '/currency/create', '/currency/'.CurrencyExchange::first()->id, '/reports/supplier-aging', '/reports/purchases',
            '/purchases/new/local?copy=purchase:'.$received->id, '/stock-docs/new/transfer?copy=purchase:'.$received->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/purchases/{$transit->id}")->assertSee('استلام البضاعة')->assertSee('إضافة تكلفة');
        $this->get('/reports/supplier-aging')->assertSee('مؤسسة النور للإكسسوارات')->assertSee('Shenzhen Mobile Trading Co.');
        $this->get('/currency')->assertSee('بانتظار الدولار');
        $ret = \App\Models\PurchaseReturn::first();
        foreach (['/purchase-returns', '/purchase-returns/'.$ret->id, '/purchase-returns/create?invoice='.$received->id, "/purchases/{$ret->purchase_invoice_id}"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/purchases/{$ret->purchase_invoice_id}")->assertSee($ret->number)->assertSee('مردود');
        $this->get('/purchases/'.PurchaseInvoice::where('status', 'cancelled')->value('id'))->assertSee('ملغاة')->assertSee('المورد لم يوفّر الكمية')->assertDontSee('استلام البضاعة');
        $this->get('/reports/purchases?from='.now()->subYear()->toDateString())->assertSee($ret->number)->assertDontSee('DP-551');
        $this->get('/purchase-returns/create?invoice='.$transit->id)->assertNotFound();
        $this->get('/purchase-returns/create')->assertOk();
        $this->getJson('/purchase-returns/lookup?number='.$received->number)->assertOk()->assertJsonPath('id', $received->id);
        $this->getJson('/purchase-returns/lookup?number=XX-404')->assertNotFound();
    }

    public function test_return_and_cancel_via_forms(): void
    {
        $this->as('admin');
        $inv = PurchaseInvoice::where('status', 'received')->with('lines')->first();
        $line = $inv->lines->first();
        $base = ['return_date' => now()->toDateString(), 'refund_type' => 'supplier', 'purchase_invoice_id' => $inv->id, 'warehouse_id' => $inv->warehouse_id];
        $this->post('/purchase-returns', $base + ['lines' => [['invoice_line_id' => $line->id, 'qty' => $line->qty + 1]]])->assertSessionHasErrors();
        $this->post('/purchase-returns', $base + ['lines' => [['invoice_line_id' => $line->id, 'qty' => 1]]])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, \App\Models\PurchaseReturn::where('purchase_invoice_id', $inv->id)->count());

        $transit = PurchaseInvoice::where('status', 'in_transit')->first();
        $this->post("/purchases/{$transit->id}/cancel", ['cancel_date' => now()->toDateString()])->assertSessionHasErrors('reason');
        $this->post("/purchases/{$transit->id}/cancel", ['cancel_date' => now()->toDateString(), 'reason' => 'تجربة'])->assertRedirect();
        $this->assertSame('cancelled', $transit->fresh()->status);

        // مسؤول المشتريات: مردود نعم، إلغاء لا
        $this->as('purchaser1');
        $this->get('/purchase-returns/create?invoice='.$inv->id)->assertOk();
        $imp = PurchaseInvoice::where('kind', 'import')->where('status', 'received')->first();
        $this->post("/purchases/{$imp->id}/cancel", ['cancel_date' => now()->toDateString(), 'reason' => 'x'])->assertForbidden();
    }

    public function test_local_purchase_via_form_and_validation(): void
    {
        $this->as('admin');
        $wh = Warehouse::first();
        $item = Item::where('code', 'P00007')->first();
        $cash = Account::where('system_key', 'cash_lyd.branch.'.$wh->branch_id)->first();
        $r = $this->post('/purchases/new/local', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'payment_type' => 'cash', 'pay_account_id' => $cash->id,
            'lines' => [['item_id' => $item->id, 'qty' => 4, 'unit_price' => '17.5']], 'costs' => [['description' => 'توصيل', 'amount' => '2', 'pay_account_id' => $cash->id]]]);
        $inv = PurchaseInvoice::latest('id')->first();
        $r->assertRedirect("/purchases/{$inv->id}");
        $this->assertSame('72.000', $inv->total_cost);
        $this->assertSame('18.000', $inv->lines->first()->unit_cost);

        // الآجل بدون مورد يُرفض برسالة واضحة
        $this->from('/purchases/new/local')->post('/purchases/new/local', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'payment_type' => 'credit',
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '10']]])->assertRedirect('/purchases/new/local')->assertSessionHasErrors('accounting');

        // رقم هاتف المورد إلزامي
        $this->post('/suppliers', ['name' => 'بدون هاتف', 'currency_code' => 'LYD'])->assertSessionHasErrors('phone');
    }

    public function test_receive_import_via_form(): void
    {
        $this->as('admin');
        $inv = PurchaseInvoice::where('status', 'in_transit')->first();
        $this->post("/purchases/{$inv->id}/costs", ['cost_date' => now()->toDateString(), 'description' => 'تخليص', 'currency_code' => 'LYD', 'amount' => '140', 'source' => 'account',
            'pay_account_id' => Account::where('system_key', 'cash_lyd.branch.'.$inv->branch_id)->value('id')])->assertRedirect();
        $this->post("/purchases/{$inv->id}/receive", ['received_date' => now()->toDateString(), 'warehouse_id' => $inv->warehouse_id])->assertRedirect("/purchases/{$inv->id}");
        $inv->refresh();
        $this->assertSame('received', $inv->status);
        $this->assertSame('0.000', app(\App\Services\Accounting\LedgerService::class)->balance(Account::bySystemKey('goods_in_transit')));

        // حركة الصنف تُظهر المورد
        $this->get('/reports/item-ledger?item_id='.$inv->lines->first()->item_id)->assertSee('Shenzhen Mobile Trading Co.')->assertSee($inv->number);
    }

    public function test_purchaser_is_limited_to_branch_and_has_no_treasury(): void
    {
        $u = $this->as('purchaser1');
        $this->get('/purchases/new/local')->assertOk()->assertDontSee('صندوق الفرع الثاني');
        $this->get('/purchases/new/import')->assertOk();
        $other = PurchaseInvoice::where('branch_id', '!=', $u->branch_id)->first();
        $this->get("/purchases/{$other->id}")->assertForbidden();
        $this->get('/purchases')->assertOk()->assertDontSee($other->number);
        $this->get('/currency')->assertForbidden();
        $this->get('/supplier-payments/create')->assertForbidden();

        // لا يستطيع الشراء لمستودع فرع آخر
        $w2 = Warehouse::where('branch_id', '!=', $u->branch_id)->first();
        $this->from('/purchases/new/local')->post('/purchases/new/local', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $w2->id, 'payment_type' => 'credit',
            'supplier_id' => Supplier::where('currency_code', 'LYD')->value('id'), 'lines' => [['item_id' => Item::value('id'), 'qty' => 1, 'unit_price' => '5']]])
            ->assertSessionHasErrors('accounting');

        $this->as('cashier1');
        $this->get('/purchases')->assertForbidden();
        $this->get('/suppliers')->assertForbidden();
    }

    public function test_usd_payment_screen_and_fx_receive(): void
    {
        $this->as('admin');
        $s = Supplier::where('currency_code', 'USD')->first();
        $this->post('/supplier-payments', ['payment_date' => now()->toDateString(), 'supplier_id' => $s->id, 'pay_account_id' => Account::bySystemKey('usd_safe')->id, 'amount' => '100'])->assertRedirect();
        $this->get('/supplier-payments/'.SupplierPayment::latest('id')->value('id'))->assertSee('فروقات أسعار الصرف');

        $ex = CurrencyExchange::where('status', 'pending')->first();
        $this->post("/currency/{$ex->id}/receive", ['received_date' => now()->toDateString()])->assertRedirect("/currency/{$ex->id}");
        $this->assertSame('0.000', app(\App\Services\Accounting\LedgerService::class)->balance(Account::bySystemKey('fx_purchase_clearing')));
    }

    public function test_books_stay_balanced_and_stock_matches_ledger(): void
    {
        $this->as('admin');
        $tb = app(\App\Services\Accounting\LedgerService::class)->trialBalance(now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertSame($tb['totals']['close_d'], $tb['totals']['close_c']);
        $this->get('/reports/stock')->assertOk()->assertDontSee('غير مطابق');
    }
}
