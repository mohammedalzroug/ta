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

    public function test_opening_excel_fixed_assets_with_accumulated_depreciation(): void
    {
        $b2 = Branch::create(['code' => 'B2', 'name' => 'الثاني']);
        app(AccountService::class)->ensureBranchAccounts($b2);
        app(\App\Services\Finance\FixedAssetService::class)->seedDefaults();
        $svc = app(OpeningEntryImportService::class);
        $date = now()->startOfYear()->toDateString();
        $csv = tempnam(sys_get_temp_dir(), 'op').'.csv';
        $h = implode(',', array_values(OpeningEntryImportService::COLUMNS));
        $row = fn (...$v) => implode(',', array_pad($v, 13, ''));
        file_put_contents($csv, implode("\n", [$h,
            $row('', 'ديكور واجهات الفرع الثاني', 24000, '', '', '', 'أصل', '', 'الأثاث والديكورات', '2023-01-01', 4800, 'الثاني'),
            $row('', 'ثلاجة عرض', 3000, '', '', '', 'أصل', '', '1202', '15/06/2024', 0, 'الرئيسي'),
            $row('', 'مصاريف تجهيز المحل', 9000, '', '', '', 'أصل', '', 'مصاريف التأسيس', '2022-03-01', 3600, 'الرئيسي', 20),
            $row('', 'رأس المال', '', 27600),
            $row('', 'أصل بلا تاريخ', 500, '', '', '', 'أصل', '', '1201', '', 0, 'الرئيسي'),
            $row('', 'أصل مجمعه أكبر', 500, '', '', '', 'أصل', '', '1201', '2020-01-01', 600, 'الرئيسي'),
            $row('', 'تصنيف بلا نسبة', 500, '', '', '', 'أصل', '', 'تصنيف غريب', '2020-01-01', 0, 'الرئيسي'),
            $row(\App\Models\AssetCategory::first()->assetAccount->code, '', 1000, ''),
        ]));
        $p = $svc->parse($csv, 'csv', null);
        $this->assertSame(4, $p['errors'], json_encode(array_column($p['rows'], 'errors'), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('رأس المال', $p['rows'][3]['account_name'] ?? 'رأس المال'); // مطابقة بالاسم
        $this->assertStringContainsString('تاريخ الشراء', implode(' ', $p['rows'][4]['errors']));
        $this->assertStringContainsString('أقل من التكلفة', implode(' ', $p['rows'][5]['errors']));
        $this->assertStringContainsString('نسبة إهلاكه', implode(' ', $p['rows'][6]['errors']));
        $this->assertStringContainsString('سطر مستقل', implode(' ', $p['rows'][7]['errors']));
        file_put_contents($csv, implode("\n", array_slice(explode("\n", file_get_contents($csv)), 0, 5)));
        $p = $svc->parse($csv, 'csv', null);
        $this->assertSame(0, $p['errors'], json_encode(array_column($p['rows'], 'errors'), JSON_UNESCAPED_UNICODE));
        $this->assertSame('0.000', $p['difference']); // 36000 مدين = 8400 مجمع + 27600 رأس مال
        $entry = $svc->import($p, $date, 'x.csv');

        $assets = \App\Models\FixedAsset::with('category')->orderBy('id')->get();
        $this->assertCount(3, $assets);
        $this->assertSame(['24000.000', '4800.000', $b2->id, $date], [$assets[0]->cost, $assets[0]->accumulated, $assets[0]->branch_id, $assets[0]->depreciated_to->toDateString()]);
        $this->assertSame('الأجهزة والمعدات', $assets[1]->category->name);
        $new = $assets[2]->category;
        $this->assertSame(['مصاريف التأسيس', 20.0], [$new->name, (float) $new->rate]);
        $this->assertSame('مجمع إهلاك مصاريف التأسيس', $new->accumAccount->name);
        $tb = app(\App\Services\Purchasing\TreasuryService::class);
        $this->assertSame(9000000, $tb->balance($new->assetAccount)['base']);
        $this->assertSame(-3600000, $tb->balance($new->accumAccount)['base']);
        $this->assertSame($entry->id, $assets[0]->journal_entry_id);
        // كل فرع يتوازن وحده: أصول الفرع الثاني ومقابلها في رأس مال الفرع الثاني، ولا موازنة بين الفروع
        $this->assertSame(0, $entry->lines()->where('account_id', Account::bySystemKey('inter_branch')->id)->count());
        foreach ($entry->lines()->get()->groupBy('branch_id') as $b => $ls) {
            $this->assertSame(0, $ls->sum(fn ($l) => \App\Support\Money::toMinor($l->debit) - \App\Support\Money::toMinor($l->credit)), "branch {$b}");
        }
        $this->assertSame(\App\Models\Branch::orderBy('id')->value('id'), $entry->lines()->where('memo', 'رأس المال')->value('branch_id') ?? $entry->lines()->where('account_id', Account::bySystemKey('capital')->id)->where('memo', 'فرق الأرصدة الافتتاحية')->value('branch_id'));
        // الإهلاك يبدأ بعد تاريخ القيد: شهر واحد للديكور = 24000 × 10% × 31/365
        $rows = app(\App\Services\Finance\FixedAssetService::class)->preview(\Illuminate\Support\Carbon::parse($date)->addDays(31)->toDateString());
        $deco = collect($rows)->first(fn ($r) => $r['asset']->id === $assets[0]->id);
        $this->assertEquals(31, $deco['days']);
        $this->assertSame((int) round(24000000 * 0.10 * 31 / 365), $deco['amount']);
        $this->assertTrue(collect(app(\App\Services\Accounting\IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));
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
        // العد الأعمى: النقد المتوقع لا يظهر في كود الصفحة، ولا إجمالي المبيعات النقدية
        $this->actingAs($cashier)->get(route('shifts.show', $shift))->assertSee('const expected = null', false);
        $this->actingAs($this->admin)->get(route('shifts.show', $shift))->assertDontSee('const expected = null', false);
        // المحاسب يرى كل شيء
        $this->actingAs($this->admin)->get(route('shifts.show', $shift))->assertSee('حركة الخزينة من المبيعات');
    }

    public function test_dedicated_fixed_assets_template_downloads_fills_and_posts(): void
    {
        app(\App\Services\Finance\FixedAssetService::class)->seedDefaults();
        $admin = $this->admin;
        $res = $this->actingAs($admin)->get(route('opening-import.template', ['scope' => 'assets']))->assertOk();
        $tpl = $res->baseResponse->getFile()->getPathname();
        $read = function ($file, $sheetNo = 1) {
            $r = new \OpenSpout\Reader\XLSX\Reader;
            $r->open($file);
            $out = [];
            foreach ($r->getSheetIterator() as $i => $sheet) {
                if ($i === $sheetNo) {
                    foreach ($sheet->getRowIterator() as $row) {
                        $out[] = $row->toArray();
                    }
                }
            }
            $r->close();

            return $out;
        };
        $rows = $read($tpl);
        $this->assertSame(array_values(OpeningEntryImportService::ASSET_COLUMNS), $rows[0]);
        $this->assertStringContainsString('الأثاث والديكورات', implode(' ', array_column($read($tpl, 2), 0)));
        $this->get(route('assets.index'))->assertSee('قالب إكسل للأصول');

        // تعبئة القالب كما هو (مع ترك سطر المثال) ورفعه
        $w = new \OpenSpout\Writer\XLSX\Writer;
        $file = tempnam(sys_get_temp_dir(), 'as').'.xlsx';
        $w->openToFile($file);
        foreach ([$rows[0], $rows[1],
            ['ديكور الفرع', 'الأثاث والديكورات', '', new \DateTimeImmutable('2023-01-15'), 24000, 4800, '', ''],
            ['كاشير وطابعة', '1212', Branch::first()->name, '10/02/2024', 6000, '', '', 'جهاز جديد'],
            ['مصاريف تجهيز المحل', 'مصاريف التأسيس', '', '2022-03-01', 9000, 3600, 0.2, ''], // خلية بتنسيق 20%
        ] as $r) {
            $w->addRow(\OpenSpout\Common\Entity\Row::fromValues($r));
        }
        $w->close();
        $svc = app(OpeningEntryImportService::class);
        $p = $svc->parse($file, 'xlsx', null);
        $this->assertSame(0, $p['errors'], json_encode(array_column($p['rows'], 'errors'), JSON_UNESCAPED_UNICODE));
        $this->assertCount(3, $p['rows']);
        $svc->import($p, now()->startOfYear()->toDateString(), 'assets.xlsx');
        $assets = \App\Models\FixedAsset::with('category')->orderBy('id')->get();
        $this->assertSame(['ديكور الفرع', 'كاشير وطابعة', 'مصاريف تجهيز المحل'], $assets->pluck('name')->all());
        $this->assertSame(['24000.000', '4800.000'], [$assets[0]->cost, $assets[0]->accumulated]);
        $this->assertSame('أجهزة الحاسوب والبرمجيات', $assets[1]->category->name);
        $this->assertSame('2024-02-10', $assets[1]->acquired_at->toDateString());
        $this->assertSame(20.0, (float) $assets[2]->category->rate);
        // القيمة الدفترية 30600 تذهب للأرصدة الافتتاحية
        $ob = app(\App\Services\Purchasing\TreasuryService::class)->balance(Account::bySystemKey('capital'));
        $this->assertEquals(30600000, $ob['base']); // دائن 30600 (بالوحدات الصغرى)
    }

    public function test_opening_posting_rejection_returns_to_upload_with_reason_not_405(): void
    {
        app(\App\Services\Finance\FixedAssetService::class)->seedDefaults();
        $csv = tempnam(sys_get_temp_dir(), 'as').'.csv';
        file_put_contents($csv, implode(',', array_values(OpeningEntryImportService::ASSET_COLUMNS))."\n".'ديكور,الأثاث والديكورات,,2000-05-01,5000,1000,,');
        $file = new \Illuminate\Http\UploadedFile($csv, 'assets.csv', 'text/csv', null, true);
        // تاريخ بلا سنة مالية: المراجعة تنجح، والترحيل يُرفض
        $res = $this->from(route('opening-import.create'))->post(route('opening-import.preview'), ['file' => $file, 'entry_date' => '2001-01-01'])->assertOk()->assertSee('ديكور');
        preg_match('/name="token" value="([^"]+)"/', $res->getContent(), $m);
        $this->from(route('opening-import.preview'))->post(route('opening-import.store'), ['token' => $m[1]])
            ->assertRedirect(route('opening-import.create'))->assertSessionHasErrors('accounting');
        $this->assertStringContainsString('لا توجد سنة مالية', session('errors')->first('accounting'));
        $this->assertSame(0, \App\Models\FixedAsset::count());
        // أصل تاريخ شرائه بعد تاريخ القيد: يظهر بالأحمر في المراجعة نفسها قبل الترحيل
        $file2 = new \Illuminate\Http\UploadedFile($csv, 'assets.csv', 'text/csv', null, true);
        $this->post(route('opening-import.preview'), ['file' => $file2, 'entry_date' => '1999-12-31'])->assertOk()
            ->assertSee('تاريخ الشراء 2000-05-01 بعد تاريخ القيد 1999-12-31')->assertDontSee('ترحيل القيد الافتتاحي؟');
        // تحديث صفحة المراجعة أو الرجوع إليها
        $this->get(route('opening-import.preview'))->assertRedirect(route('opening-import.create'));
        // أي خطأ محاسبي مرسَل من صفحة لا تُفتح مباشرة: يعود للرئيسية مع الرسالة بدل 405
        $this->assertSame(url('/'), \App\Support\SafeBack::target(route('accounts.quick')));
        $this->assertSame(route('assets.index'), \App\Support\SafeBack::target(route('assets.index')));
        $this->post(route('opening-import.template'))->assertStatus(405)->assertSee('هذه الصفحة لا تُفتح مباشرة');
    }
}
