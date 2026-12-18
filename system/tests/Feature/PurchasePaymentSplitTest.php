<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseInvoice;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\LedgerService;
use App\Services\Purchasing\SupplierService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** سداد فواتير المشتريات نقداً + بطاقة/تحويل مصرفي معاً، وطباعة الملصقات من فاتورة المشتريات */
class PurchasePaymentSplitTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $w1;

    private Item $phone;

    private Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b1 = Branch::create(['code' => 'B1', 'name' => 'الأول']);
        app(AccountService::class)->ensureBranchAccounts($b1);
        $this->w1 = Warehouse::ensureDefaultFor($b1);
        $admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b1->id]);
        $this->actingAs($admin);
        $cat = ItemCategory::create(['name' => 'هواتف']);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => $cat->id, 'sale_price' => 1000, 'barcode' => '555']);
        $this->sup = app(SupplierService::class)->create(['name' => 'مورد', 'phone' => '0910000000', 'currency_code' => 'LYD', 'payment_days' => 30]);
        app(JournalService::class)->post(['entry_date' => now()->subDay()->toDateString(), 'description' => 'رأس مال', 'lines' => [
            ['account' => $this->cash(), 'debit' => 5000], ['account' => $this->bank(), 'debit' => 5000], ['account' => 'capital', 'credit' => 10000],
        ]]);
    }

    private function cash(): Account
    {
        return Account::where('system_key', 'cash_lyd.branch.'.$this->w1->branch_id)->first();
    }

    private function bank(): Account
    {
        return Account::where('code', '110301')->first();
    }

    private function bal(Account $a): string
    {
        return app(LedgerService::class)->balance($a);
    }

    private function invoice(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post('/purchases/new/local', [
            'invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'cash',
            'lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'unit_price' => '600']],
        ] + $extra);
    }

    public function test_cash_purchase_split_between_box_and_bank_card(): void
    {
        $this->invoice(['payments' => [
            ['method' => 'cash', 'account_id' => $this->cash()->id, 'amount' => '500'],
            ['method' => 'card', 'account_id' => $this->bank()->id, 'amount' => '700', 'reference' => 'TX-99'],
        ]])->assertRedirect()->assertSessionHas('labels_hint');

        $inv = PurchaseInvoice::latest('id')->first();
        $this->assertCount(2, $inv->payments);
        $this->assertSame('TX-99', $inv->payments->firstWhere('method', 'card')->reference);
        $this->assertSame('4500.000', $this->bal($this->cash()));
        $this->assertSame('4300.000', $this->bal($this->bank()));
        $this->get("/purchases/{$inv->id}")->assertOk()->assertSee('بطاقة')->assertSee('TX-99')->assertSee('طباعة الملصقات');
    }

    public function test_split_must_equal_total_and_method_must_match_account(): void
    {
        $this->invoice(['payments' => [
            ['method' => 'cash', 'account_id' => $this->cash()->id, 'amount' => '500'],
            ['method' => 'transfer', 'account_id' => $this->bank()->id, 'amount' => '600'],
        ]])->assertSessionHasErrors();
        $this->invoice(['payments' => [['method' => 'card', 'account_id' => $this->cash()->id, 'amount' => '']]])->assertSessionHasErrors();
        $this->invoice(['payments' => [['method' => 'cash', 'account_id' => $this->bank()->id, 'amount' => '']]])->assertSessionHasErrors();
        $this->assertSame(0, PurchaseInvoice::count());

        // صف واحد بلا مبلغ = تحويل مصرفي بالقيمة كاملة
        $this->invoice(['payments' => [['method' => 'transfer', 'account_id' => $this->bank()->id, 'amount' => '', 'reference' => 'حوالة 12']]])->assertSessionHasNoErrors();
        $this->assertSame('3800.000', $this->bal($this->bank()));
        // التوافق مع الحقل القديم
        $this->invoice(['pay_account_id' => $this->cash()->id])->assertSessionHasNoErrors();
        $this->assertSame('3800.000', $this->bal($this->cash()));
        $this->assertSame('cash', PurchaseInvoice::latest('id')->first()->payments->first()->method);
    }

    public function test_supplier_payment_split_cash_and_bank_transfer(): void
    {
        $this->post('/purchases/new/local', [
            'invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'payment_type' => 'credit', 'supplier_id' => $this->sup->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 2, 'unit_price' => '1000']],
        ])->assertSessionHasNoErrors();

        $this->get('/supplier-payments/create?supplier_id='.$this->sup->id)->assertOk()->assertSee('دفع متعدد');
        $this->post('/supplier-payments', ['payment_date' => now()->toDateString(), 'supplier_id' => $this->sup->id, 'payments' => [
            ['method' => 'cash', 'account_id' => $this->cash()->id, 'amount' => '800'],
            ['method' => 'transfer', 'account_id' => $this->bank()->id, 'amount' => '1200', 'reference' => 'TRF-1'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, SupplierPayment::count());
        $this->assertSame('transfer', SupplierPayment::where('reference', 'TRF-1')->value('method'));
        $this->assertSame('0.000', $this->bal($this->sup->account));
        $this->assertSame('4200.000', $this->bal($this->cash()));
        $this->assertSame('3800.000', $this->bal($this->bank()));

        // البطاقة من صندوق مرفوضة
        $this->post('/supplier-payments', ['payment_date' => now()->toDateString(), 'supplier_id' => $this->sup->id, 'payments' => [
            ['method' => 'card', 'account_id' => $this->cash()->id, 'amount' => '10'],
        ]])->assertSessionHasErrors();
        $this->assertSame(2, SupplierPayment::count());
    }

    public function test_labels_from_purchase_invoice_for_one_item_or_all(): void
    {
        $this->invoice(['pay_account_id' => $this->cash()->id]);
        $inv = PurchaseInvoice::latest('id')->first();
        $this->get("/purchases/{$inv->id}")->assertSee('ملصقات كل الأصناف')->assertSee(route('labels.create', ['item' => $this->phone->id, 'qty' => 2]));
        $this->get(route('labels.create', ['purchase' => $inv->id]))->assertOk()->assertSee('هاتف');
        $this->get(route('labels.create', ['item' => $this->phone->id, 'qty' => 2]))->assertOk()->assertSee('هاتف');
    }
}
