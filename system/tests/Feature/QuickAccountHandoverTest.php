<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\OpeningEntryImportService;
use App\Services\Staff\ShiftService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** حساب جديد من القيود والسندات والقيد الافتتاحي، وملخص الوردية عند التسليم */
class QuickAccountHandoverTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $b = Branch::create(['code' => 'B1', 'name' => 'الرئيسي']);
        app(AccountService::class)->ensureBranchAccounts($b);
        $this->admin = User::create(['name' => 'مدير', 'username' => 'boss', 'password' => 'x', 'role_id' => Role::where('key', 'admin')->value('id'), 'branch_id' => $b->id]);
        $this->actingAs($this->admin);
    }

    public function test_quick_account_from_journal_and_vouchers(): void
    {
        $banks = Account::where('system_key', 'banks')->first();
        $this->get(route('journal.create', ['opening' => 1]))->assertOk()->assertSee('حساب جديد في دليل الحسابات');
        $this->get(route('vouchers.create', 'payment'))->assertOk()->assertSee('حساب جديد في دليل الحسابات');
        $this->get(route('vouchers.create', 'receipt'))->assertOk()->assertSee('حساب جديد في دليل الحسابات');

        $r = $this->postJson(route('accounts.quick'), ['parent_id' => $banks->id, 'name' => 'مصرف الجمهورية — فرع 2'])->assertOk()->json();
        $acc = Account::find($r['id']);
        $this->assertSame($banks->id, $acc->parent_id);
        $this->assertTrue((bool) $acc->allow_manual);
        $this->assertStringStartsWith($banks->code, $acc->code);
        // يظهر في قائمة حسابات القيد
        $this->get(route('journal.create'))->assertSee('مصرف الجمهورية — فرع 2');

        // مصروف جديد يظهر في سند الصرف
        $exp = Account::where('system_key', 'operating_expenses')->first();
        $e = $this->postJson(route('accounts.quick'), ['parent_id' => $exp->id, 'name' => 'مصروف إنترنت'])->assertOk()->json();
        $this->get(route('vouchers.create', 'payment'))->assertSee('مصروف إنترنت');

        // ممنوع تحت العملاء أو المخزون، والاسم إلزامي
        $this->postJson(route('accounts.quick'), ['parent_id' => Account::where('system_key', 'customers')->value('id'), 'name' => 'x'])->assertStatus(422);
        $this->postJson(route('accounts.quick'), ['parent_id' => Account::where('system_key', 'inventory')->value('id'), 'name' => 'x'])->assertStatus(422);
        $this->postJson(route('accounts.quick'), ['parent_id' => $banks->id, 'name' => ''])->assertStatus(422);

        // الكاشير لا يملك الصلاحية
        $cashier = User::create(['name' => 'ك', 'username' => 'c1', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id')]);
        $this->actingAs($cashier)->postJson(route('accounts.quick'), ['parent_id' => $banks->id, 'name' => 'y'])->assertForbidden();
    }

    public function test_opening_excel_creates_new_chart_account_under_parent(): void
    {
        $svc = app(OpeningEntryImportService::class);
        $csv = tempnam(sys_get_temp_dir(), 'op').'.csv';
        $h = 'رقم الحساب,اسم الحساب,مدين (د.ل),دائن (د.ل),المبلغ بالدولار,ملاحظة,نوع الطرف (عميل/مورد),الهاتف,رقم الحساب الرئيسي (لحساب جديد)';
        file_put_contents($csv, implode("\n", [$h,
            ',مصرف التجارة والتنمية,5000,,,,,,1103',
            ',جاري الشريك أحمد,,5000,,,,,3106',
            ',حساب تحت المخزون,10,,,,,,1108',
            ',بلا رئيسي,10,,,,,,',
        ]));
        $p = $svc->parse($csv, 'csv', null);
        $this->assertSame(2, $p['errors']);
        $this->assertStringContainsString('المخزون', implode(' ', $p['rows'][2]['errors']));
        $this->assertStringContainsString('رقم الحساب الرئيسي', implode(' ', $p['rows'][3]['errors']));
        file_put_contents($csv, implode("\n", array_slice(explode("\n", file_get_contents($csv)), 0, 3)));
        $p = $svc->parse($csv, 'csv', null);
        $this->assertSame(0, $p['errors']);
        $this->assertSame('حساب جديد: مصرف التجارة والتنمية', $p['rows'][0]['account_name']);
        $svc->import($p, now()->startOfYear()->toDateString(), 'x.csv');
        $bank = Account::where('name', 'مصرف التجارة والتنمية')->first();
        $this->assertSame(Account::where('code', '1103')->value('id'), $bank->parent_id);
        $this->assertSame(5000000, app(\App\Services\Purchasing\TreasuryService::class)->balance($bank)['base']);
        $this->assertSame('equity', Account::where('name', 'جاري الشريك أحمد')->value('type'));
        // إعادة الملف: الحساب موجود الآن فيُطابق بالاسم
        $p = $svc->parse($csv, 'csv', null);
        $this->assertNull($p['rows'][0]['create']);
    }

    public function test_handover_summary_respects_settings(): void
    {
        $cashier = User::create(['name' => 'كاشير', 'username' => 'c2', 'password' => 'x', 'role_id' => Role::where('key', 'cashier')->value('id'), 'branch_id' => $this->admin->branch_id]);
        $shift = app(ShiftService::class)->open($cashier);
        $this->actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertSee('ملخص ورديتك')->assertSee('رصيد الكاش المفروض تسليمه');

        $this->actingAs($this->admin)->get(route('settings.edit'))->assertOk()->assertSee('ما يظهر للموظف في ملخص ورديته')->assertSee('تُعدّ الوردية منتهية بعد توقف');
        Setting::put('handover_show_cash', '0');
        Setting::put('handover_show_services', '0');
        $this->actingAs($cashier)->get(route('shifts.show', $shift))->assertOk()->assertSee('ملخص ورديتك')->assertDontSee('رصيد الكاش المفروض تسليمه')->assertDontSee('حركة الخزينة من المبيعات');
        // المحاسب يرى كل شيء
        $this->actingAs($this->admin)->get(route('shifts.show', $shift))->assertSee('حركة الخزينة من المبيعات');
    }
}
