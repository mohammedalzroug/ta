<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\Finance\FixedAssetService;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** أصل قائم أُدخل دون مجمع إهلاكه السابق: يُضاف لاحقاً، ولا يُحمّل إهلاك ما قبل القيد على مصروف السنة */
class AssetOpeningAccumTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_missing_opening_accumulated_then_depreciation_starts_after_entry(): void
    {
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);
        $svc = app(FixedAssetService::class);
        $svc->seedDefaults();
        $cat = AssetCategory::where('name', 'أجهزة الحاسوب والبرمجيات')->first(); // 25%
        $entry = now()->toDateString();
        $acq = now()->subMonths(10)->toDateString();
        $this->post(route('assets.store'), ['name' => 'كاميرات', 'asset_category_id' => $cat->id, 'acquired_at' => $acq, 'cost' => 12000, 'salvage' => 0,
            'funding' => 'opening', 'entry_date' => $entry, 'opening_accumulated' => 0])->assertSessionHasNoErrors();
        $a = FixedAsset::where('name', 'كاميرات')->first();
        // بلا مجمع سابق: الإهلاك من تاريخ الاقتناء حتى تاريخ ترحيل الفترة
        $this->assertNull($a->depreciated_to);
        $row = collect($svc->preview($entry))->first(fn ($r) => $r['asset']->id === $a->id);
        $this->assertSame($acq, $row['from']);
        $this->get(route('assets.index'))->assertOk()->assertSee('مجمع سابق');

        $cap = fn () => app(\App\Services\Accounting\LedgerService::class)->balance(Account::bySystemKey('capital'));
        $before = (float) $cap();
        $acc = fn () => app(\App\Services\Purchasing\TreasuryService::class)->balance($cat->accumAccount)['base'];
        $accBefore = $acc();
        $this->post(route('assets.opening-accum', $a), ['accumulated' => '2500'])->assertRedirect()->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('2500.000', $a->accumulated);
        $this->assertEqualsWithDelta($before - 2500, (float) $cap(), 0.001); // مدين رأس المال
        $this->assertSame($accBefore - 2500000, $acc());
        // أقل من المسجل يُرفض، وأكثر من التكلفة يُرفض
        $this->post(route('assets.opening-accum', $a), ['accumulated' => '2000'])->assertSessionHasErrors();
        $this->post(route('assets.opening-accum', $a), ['accumulated' => '13000'])->assertSessionHasErrors();
        // بعد ترحيل إهلاك لا يُعدّل المجمع السابق
        $svc->run(now()->addMonth()->toDateString(), $admin);
        $this->post(route('assets.opening-accum', $a), ['accumulated' => '3000'])->assertSessionHasErrors();
        $this->get(route('assets.index'))->assertDontSee('data-url="'.route('assets.opening-accum', $a).'"', false);
        $this->assertTrue(collect(app(\App\Services\Accounting\IntegrityChecker::class)->run())->every(fn ($c) => $c['ok']));
    }

    public function test_asset_bought_in_february_depreciates_from_purchase_in_year_end_entry(): void
    {
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);
        $svc = app(FixedAssetService::class);
        $svc->seedDefaults();
        $cat = AssetCategory::where('name', 'أجهزة الحاسوب والبرمجيات')->first(); // 25%
        $y = now()->year;
        foreach (['existing', 'opening'] as $f) {
            $this->post(route('assets.store'), ['name' => "كاميرات $f", 'asset_category_id' => $cat->id, 'acquired_at' => "$y-02-01", 'cost' => 12000, 'salvage' => 0, 'funding' => $f,
                'money_account_id' => Account::where('system_key', 'like', 'cash_lyd.branch.%')->value('id'), 'entry_date' => "$y-02-01", 'opening_accumulated' => 0])->assertSessionHasNoErrors();
        }
        // قيد نهاية السنة: من 1 فبراير حتى 31 ديسمبر = 334 يوماً
        $rows = collect($svc->preview("$y-12-31"))->filter(fn ($r) => str_starts_with($r['asset']->name, 'كاميرات'));
        $this->assertCount(2, $rows);
        foreach ($rows as $r) {
            $this->assertSame("$y-02-01", $r['from']);
            $this->assertEquals(334, $r['days']);
            $this->assertSame((int) round(12000000 * 0.25 * 334 / 365), $r['amount']); // 2745.205
        }
    }
}
