<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesHttpTest extends TestCase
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

    public function test_admin_opens_all_sales_screens(): void
    {
        $this->as('admin');
        $inv = SalesInvoice::where('kind', 'pos')->whereNotNull('customer_id')->first();
        $usd = SalesInvoice::where('currency_code', 'USD')->first();
        $c = Customer::first();
        foreach (['/sales/new/pos', '/sales/new/wholesale', '/sales', '/sales/'.$inv->id, '/sales/'.$inv->id.'/receipt', '/sales/'.$usd->id,
            '/sales-returns', '/sales-returns/create', '/sales-returns/create?invoice='.$inv->id, '/sales-returns/'.SalesReturn::first()->id,
            '/customers', '/customers/create', '/customers/'.$c->id, '/customers/'.$c->id.'/edit', '/customers/'.Customer::where('currency_code', 'USD')->value('id'),
            '/customer-receipts', '/customer-receipts/create', '/customer-receipts/create?customer_id='.$c->id, '/customer-receipts/'.CustomerReceipt::first()->id,
            '/reports/customer-aging', '/reports/sales?from='.now()->subMonth()->toDateString(), '/sales/new/pos?copy=sale:'.$inv->id,
            '/purchase-returns/create', '/sales?q=356789100000011'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/reports/customer-aging')->assertSee('شركة الريان للاتصالات')->assertSee('Benghazi Mobile Center');
        $this->get('/sales?q=356789100000011')->assertSee($inv->number);
        $this->getJson('/sales-returns/lookup?number='.$inv->number)->assertOk()->assertJsonPath('id', $inv->id)->assertJsonPath('party_name', 'محمد علي');
        $this->getJson('/sales-returns/lookup?number=356789100000011')->assertOk()->assertJsonPath('id', $inv->id);
        // الأرقام المكتوبة تُطابق آخر رقم الفاتورة وليس المعرّف الداخلي
        $last = \App\Models\SalesInvoice::where('number', 'like', 'PS-%')->orderByDesc('id')->first();
        $suffix = (string) (int) substr($last->number, -5);
        $this->getJson('/sales-returns/lookup?number='.$suffix)->assertOk()->assertJsonPath('number', $last->number);
        $this->getJson('/customers/search?q=0917')->assertOk()->assertJsonPath('0.name', 'محمد علي');
    }

    public function test_pos_sale_via_form_with_split_payment(): void
    {
        $u = $this->as('cashier1');
        $wh = Warehouse::where('branch_id', $u->branch_id)->first();
        $item = Item::where('code', 'P00009')->first(); // 15 د.ل
        $cash = Account::where('system_key', 'cash_lyd.branch.'.$u->branch_id)->first();
        $before = StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->value('qty');
        $this->post('/sales/new/pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $wh->id,
            'lines' => [['item_id' => $item->id, 'qty' => 2, 'unit_price' => '1']],
            'payments' => [['method' => 'cash', 'amount' => '20', 'account_id' => $cash->id], ['method' => 'card', 'amount' => '10', 'reference' => 'AUTH-7731']]])
            ->assertRedirect('/sales/new/pos')->assertSessionHas('success');
        $inv = SalesInvoice::latest('id')->first();
        $this->assertSame('30.000', $inv->total); // الكاشير لا يغيّر السعر
        $this->assertSame($before - 2, StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->value('qty'));
        $this->get('/sales/new/pos')->assertSee($inv->number)->assertSee('طباعة الإيصال');
        // رقم التفويض يُحفظ ويظهر في الفاتورة والإيصال ويمكن البحث به
        $this->assertSame('AUTH-7731', $inv->payments->firstWhere('method', 'card')->reference);
        $this->assertNull($inv->payments->firstWhere('method', 'cash')->reference);
        $this->get('/sales/'.$inv->id)->assertSee('رقم التفويض: AUTH-7731');
        $this->get('/sales/'.$inv->id.'/receipt')->assertSee('AUTH-7731');
        // الكاشير يتصفح فواتير فرعه افتراضياً (قراءة فقط) للمراجعة
        $other = SalesInvoice::where('created_by', '!=', $u->id)->first();
        $mine = SalesInvoice::where('created_by', '!=', $u->id)->where('branch_id', $u->branch_id)->first();
        $this->get('/sales')->assertOk()->assertSee('تصفح فواتير المبيعات');
        if ($mine) {
            $this->get('/sales/'.$mine->id)->assertOk();
        }
        $foreign = SalesInvoice::where('branch_id', '!=', $u->branch_id)->first();
        if ($foreign) {
            $this->get('/sales/'.$foreign->id)->assertForbidden(); // فروع أخرى ممنوعة
        }
        // بعد سحب صلاحية التصفح: ممنوعة، وبعد منح «مراجعة فواتير الوردية» يرى فواتيره اليوم فقط
        $u->role->permissions()->detach(\App\Models\Permission::where('key', 'sales.browse')->pluck('id'));
        $this->actingAs($u = User::find($u->id));
        $this->get('/sales')->assertForbidden();
        $this->get('/sales/new/pos')->assertDontSee('فواتيري اليوم');
        $this->get('/sales/'.$other->id)->assertForbidden();
        $u->role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('key', 'sales.review_shift')->pluck('id'));
        $this->actingAs($u = User::find($u->id));
        $this->get('/sales?q=AUTH-7731')->assertOk()->assertSee($inv->number);
        $this->get('/sales')->assertSee('فواتيري اليوم')->assertSee($inv->number)->assertDontSee($other->number);
        $this->get('/sales/new/pos')->assertSee('فواتيري اليوم');
        $this->get('/sales/'.$other->id)->assertForbidden();
        $this->get('/')->assertRedirect('/sales/new/pos');
        $this->get('/items')->assertForbidden(); // لا يرى شاشات المخزون
        $this->get('/customer-receipts/create')->assertForbidden();
        // الكاشير لا يبيع آجلاً لعميل عليه دين متأخر أكثر من 90 يوماً
        $rayan = Customer::where('name', 'شركة الريان للاتصالات')->first();
        $this->post('/sales/new/pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'customer_id' => $rayan->id,
            'lines' => [['item_id' => $item->id, 'qty' => 1]], 'payments' => [['method' => 'credit', 'amount' => '15']]])
            ->assertSessionHasErrors();
        // صلاحيات الكاشير
        $this->get('/sales/new/wholesale')->assertForbidden();
        $this->get('/sales-returns/create')->assertForbidden();
        $this->get('/reports/sales')->assertForbidden();
    }

    public function test_free_and_invoice_returns_via_forms(): void
    {
        $this->as('admin');
        $item = Item::where('code', 'P00007')->first();
        $wh = Warehouse::where('code', 'WB1')->first();
        $cash = Account::where('system_key', 'cash_lyd.branch.'.$wh->branch_id)->first();
        $before = StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->value('qty');
        // مرتجع مبيعات حر بالكود، نقداً
        $this->post('/sales-returns', ['return_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'refund_type' => 'cash', 'refund_account_id' => $cash->id,
            'lines' => [['item_id' => $item->id, 'qty' => 2, 'unit_price' => '35']]])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($before + 2, StockBalance::where('item_id', $item->id)->where('warehouse_id', $wh->id)->value('qty'));
        // مرتجع آجل بدون عميل مرفوض
        $this->post('/sales-returns', ['return_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'refund_type' => 'credit',
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '35']]])->assertSessionHasErrors();
        // من فاتورة: خصم من حساب العميل
        $inv = SalesInvoice::where('customer_id', Customer::where('name', 'محمد علي')->value('id'))->where('kind', 'pos')->latest('id')->first();
        $this->post('/sales-returns', ['return_date' => now()->toDateString(), 'sales_invoice_id' => $inv->id, 'warehouse_id' => $inv->warehouse_id, 'refund_type' => 'credit',
            'lines' => [['invoice_line_id' => $inv->lines[0]->id, 'qty' => 1]]])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, SalesReturn::where('sales_invoice_id', $inv->id)->count());
        // مردود مشتريات حر بالكود على مورد
        $this->post('/purchase-returns', ['return_date' => now()->toDateString(), 'warehouse_id' => $wh->id, 'refund_type' => 'supplier',
            'supplier_id' => \App\Models\Supplier::where('currency_code', 'LYD')->value('id'),
            'lines' => [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '18']]])->assertRedirect()->assertSessionHas('success');
    }

    public function test_customer_receipt_and_quick_customer_from_pos(): void
    {
        $this->as('cashier1');
        $this->postJson('/customers', ['name' => 'زبون جديد', 'phone' => '0911112222'])->assertOk()->assertJsonPath('name', 'زبون جديد');
        $c = Customer::where('name', 'محمد علي')->first();
        $this->get('/customers/'.$c->id)->assertOk()->assertSee('محمد علي'); // يرى العميل ودينه
        // القبض صلاحية يمنحها المدير
        $u = User::where('username', 'cashier1')->first();
        $u->role->permissions()->syncWithoutDetaching(\App\Models\Permission::where('key', 'customer_receipts.create')->pluck('id'));
        $this->actingAs($u = User::find($u->id));
        $cash = Account::where('system_key', 'cash_lyd.branch.'.$u->branch_id)->first();
        $this->post('/customer-receipts', ['receipt_date' => now()->toDateString(), 'customer_id' => $c->id, 'account_id' => $cash->id, 'amount' => '100'])
            ->assertRedirect()->assertSessionHas('success');
    }

    public function test_books_balanced_after_sales(): void
    {
        $this->as('admin');
        $tb = app(\App\Services\Accounting\LedgerService::class)->trialBalance(now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertSame($tb['totals']['close_d'], $tb['totals']['close_c']);
        $this->get('/reports/stock')->assertOk()->assertDontSee('غير مطابق');
        $this->get('/reports/item-ledger?item_id='.Item::where('code', 'P00001')->value('id'))->assertSee('محمد علي');
    }
}
