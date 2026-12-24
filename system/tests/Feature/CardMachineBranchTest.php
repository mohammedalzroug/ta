<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\IntegrityChecker;
use App\Services\Finance\CardSettlementService;
use App\Services\Inventory\StockDocumentService;
use App\Services\Sales\SalesService;
use App\Support\Money;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ماكينة البطاقة: الفاتورة في الفرع الأول والقيمة على ماكينة الفرع الثاني، وتسوية كل ماكينة وحدها */
class CardMachineBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Branch $b1;

    private Branch $b2;

    private Warehouse $w1;

    private Item $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->b1 = Branch::create(['code' => 'B1', 'name' => 'الرئيسي']);
        $this->b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        foreach ([$this->b1, $this->b2] as $b) {
            app(AccountService::class)->ensureBranchAccounts($b);
        }
        $this->w1 = Warehouse::ensureDefaultFor($this->b1);
        Warehouse::ensureDefaultFor($this->b2);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->cashier = User::create(['name' => 'كاشير', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->b1->id]);
        $this->actingAs($this->admin);
        $this->phone = Item::create(['code' => 'P1', 'name' => 'هاتف', 'category_id' => ItemCategory::create(['name' => 'هواتف'])->id, 'sale_price' => 1000]);
        app(StockDocumentService::class)->postOpening(['doc_date' => now()->startOfMonth()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 5, 'unit_cost' => '700']]]);
    }

    /** رصيد وسيط البطاقات في فرع (بالدينار) */
    private function clearing(Branch $b): float
    {
        $id = Account::bySystemKey('card_clearing')->id;
        $r = JournalLine::where('account_id', $id)->where('branch_id', $b->id)->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();

        return (Money::toMinor($r->d) - Money::toMinor($r->c)) / 1000;
    }

    public function test_card_on_other_branch_machine_goes_to_that_branch_and_invoice_stays(): void
    {
        $this->actingAs($this->cashier)->get(route('sales.create', 'pos'))->assertOk()->assertSee('ماكينة الثاني');
        // 2000: 600 نقداً + 400 بطاقة ماكينة الفرع + 1000 بطاقة ماكينة الفرع الثاني
        $this->post(route('sales.store', 'pos'), ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => '600'], ['method' => 'card', 'amount' => '400'],
                ['method' => 'card', 'amount' => '1000', 'machine_branch_id' => $this->b2->id, 'reference' => 'A77']]])->assertRedirect()->assertSessionHasNoErrors();
        $inv = \App\Models\SalesInvoice::latest('id')->first();
        $this->assertSame($this->b1->id, $inv->branch_id);
        $this->assertSame($this->b2->id, $inv->payments->firstWhere('reference', 'A77')->machine_branch_id);
        $this->assertSame(400.0, $this->clearing($this->b1));
        $this->assertSame(1000.0, $this->clearing($this->b2));
        // الإيراد كله في الفرع الأول
        $sales = Account::bySystemKey('sales_revenues')->descendantIds(Account::query()->get(['id', 'parent_id']));
        $this->assertSame(0, (int) JournalLine::whereIn('account_id', $sales)->where('branch_id', $this->b2->id)->count());
        $this->actingAs($this->admin)->get(route('sales.show', $inv))->assertOk()->assertSee('ماكينة الثاني');

        // تسوية كل ماكينة وحدها
        $svc = app(CardSettlementService::class);
        $this->assertSame('1000.000', $svc->preview(now()->toDateString(), $this->b2->id)['day']);
        $this->assertSame('400.000', $svc->preview(now()->toDateString(), $this->b1->id)['open']);
        $this->get(route('card-settlements.index', ['branch' => $this->b2->id]))->assertOk()->assertSee('ماكينة الثاني');
        $this->post(route('card-settlements.store'), ['settle_date' => now()->toDateString(), 'gross' => '1000', 'branch_id' => $this->b2->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->clearing($this->b2));
        $this->assertSame(400.0, $this->clearing($this->b1));
        // لا يُسوّى على ماكينة أكثر مما عليها
        $this->post(route('card-settlements.store'), ['settle_date' => now()->toDateString(), 'gross' => '500', 'branch_id' => $this->b1->id])->assertSessionHasErrors();
        $svc->post(['settle_date' => now()->toDateString(), 'gross' => '400', 'branch_id' => $this->b1->id], $this->admin);
        $this->assertSame(0.0, $this->clearing($this->b1));
        $this->assertSame('0.000', $svc->preview(now()->toDateString())['open']);
        $this->assertTrue(collect(app(IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));
    }

    public function test_same_branch_machine_is_ignored_and_unknown_branch_rejected(): void
    {
        $sell = fn ($machine) => app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1]], 'payments' => [['method' => 'card', 'amount' => '1000', 'machine_branch_id' => $machine]]], $this->admin);
        $inv = $sell($this->b1->id);
        $this->assertNull($inv->payments[0]->machine_branch_id);
        $this->expectException(\App\Exceptions\AccountingException::class);
        $sell(999);
    }

    public function test_all_machines_settlement_is_split_by_branch_so_no_double_settlement(): void
    {
        $sell = fn ($machine, $amt) => app(SalesService::class)->post('pos', ['invoice_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id,
            'lines' => [['item_id' => $this->phone->id, 'qty' => 1, 'unit_price' => $amt]], 'payments' => [['method' => 'card', 'amount' => $amt, 'machine_branch_id' => $machine]]], $this->admin);
        $sell(null, '1000');            // ماكينة الفرع الأول
        $sell($this->b2->id, '1000');   // ماكينة الفرع الثاني
        $svc = app(CardSettlementService::class);
        $d = now()->toDateString();
        // تسوية «كل الماكينات» بـ 1000: تُخصم من الفرع الأول (بالترتيب) ولا يبقى له رصيد يُسوّى مرة ثانية
        $svc->post(['settle_date' => $d, 'gross' => '1000'], $this->admin);
        $this->assertSame(0.0, $this->clearing($this->b1));
        $this->assertSame(1000.0, $this->clearing($this->b2));
        $this->assertSame('0.000', $svc->preview($d, $this->b1->id)['open']);
        $this->assertSame('1000.000', $svc->preview($d, $this->b2->id)['open']);
        $this->expectException(\App\Exceptions\AccountingException::class);
        $svc->post(['settle_date' => $d, 'gross' => '1000', 'branch_id' => $this->b1->id], $this->admin);
    }
}
