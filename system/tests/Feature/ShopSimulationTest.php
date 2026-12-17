<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\JournalLine;
use App\Models\SalesInvoice;
use App\Models\Shift;
use App\Services\Simulation\ShopSimulator;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** سنة كاملة مختصرة (يوم من كل 20 + آخر كل شهر) تمر بكل الدورة المستندية ثم إقفال السنة */
class ShopSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_year_simulation_closes_the_year_and_passes_integrity(): void
    {
        $this->seed(BaseSeeder::class);
        $year = now()->year - 1;
        $r = (new ShopSimulator(7))->run($year, 0.05, 20, 2);

        // لا أخطاء برمجية (الرفض المسموح فقط رسائل ضوابط المنظومة)
        foreach ($r['stats'] as $name => $s) {
            foreach (array_keys($s['msgs']) as $msg) {
                $this->assertStringNotContainsString('Exception', $msg, "{$name}: {$msg}");
                $this->assertStringNotContainsString('Error', $msg, "{$name}: {$msg}");
            }
        }
        foreach (['القيد الافتتاحي من ملف', 'الأصناف ورصيد أول المدة', 'إقفال السنة المالية', 'توزيع الأرباح على الشركاء', 'كشف المرتبات: ترحيل', 'وردية: إقفال المحاسب',
            'استيراد: استلام في المخزن', 'صيانة: تسليم وفوترة', 'تسوية البطاقات', 'إعادة تقييم الدولار'] as $must) {
            $this->assertGreaterThan(0, $r['stats'][$must]['n'] ?? 0, "لم تُنفَّذ: {$must}");
            $this->assertSame(0, $r['stats'][$must]['err'], "رُفضت: {$must} ".json_encode($r['stats'][$must]['msgs'], JSON_UNESCAPED_UNICODE));
        }
        $this->assertTrue($r['reports']['__passed'], json_encode(collect($r['reports']['فحص سلامة المنظومة']['result'])->where('ok', false)->values(), JSON_UNESCAPED_UNICODE));

        // السنة مقفلة: حسابات الإيرادات والمصروفات صفر حتى آخر السنة، والربح وُزّع على الشريكين
        $this->assertFalse(FiscalYear::where('name', (string) $year)->first()->isOpen());
        $ids = Account::whereIn('type', ['revenue', 'expense'])->pluck('id');
        $net = JournalLine::whereIn('account_id', $ids)->whereDate('entry_date', '<=', "{$year}-12-31")->selectRaw('SUM(debit) - SUM(credit) n')->value('n');
        $this->assertEqualsWithDelta(0, (float) $net, 0.0001);
        $pl = Account::bySystemKey('current_year_pl');
        $plBal = JournalLine::where('account_id', $pl->id)->whereDate('entry_date', '<=', ($year + 1).'-01-01')->selectRaw('SUM(credit) - SUM(debit) n')->value('n');
        $this->assertEqualsWithDelta(0, (float) $plBal, 0.0001);
        $partners = Account::where('parent_id', Account::bySystemKey('partners_current')->id)->pluck('id');
        $this->assertCount(2, $partners);

        // السنة الجديدة تعمل، ولا توجد ورديات معلّقة
        $this->assertGreaterThan(0, SalesInvoice::whereYear('invoice_date', $year + 1)->count());
        $this->assertSame(0, Shift::whereIn('status', ['open', 'submitted'])->count());
        // لا يمكن الترحيل في السنة المقفلة
        $this->expectException(\App\Exceptions\AccountingException::class);
        app(\App\Services\Accounting\JournalService::class)->post(['entry_date' => "{$year}-06-01", 'description' => 'x',
            'lines' => [['account' => 'exp_misc', 'debit' => 1], ['account' => 'usd_safe', 'credit' => 1]]]);
    }
}
