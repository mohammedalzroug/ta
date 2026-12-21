<?php

namespace App\Console\Commands;

use App\Services\Simulation\ShopSimulator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * تجربة شاملة: سنة كاملة لمحل هواتف ببيانات وهمية بحجم كبير، ثم إقفال السنة وفحص السلامة.
 * تمسح قاعدة البيانات الحالية بالكامل — للتجربة فقط وليس على بيانات حقيقية.
 */
class SimulateShop extends Command
{
    protected $signature = 'shop:simulate
        {--scale=1 : حجم العمل (1 = نحو 35 فاتورة تجزئة يومياً، 2 = الضعف)}
        {--year= : السنة المالية المحاكاة (الافتراضي: السنة الماضية)}
        {--every=1 : محاكاة يوم من كل N أيام (للتجربة السريعة)}
        {--new-year-days=10 : أيام العمل في السنة الجديدة بعد الإقفال}
        {--seed=2025 : بذرة الأرقام العشوائية}
        {--years=1 : عدد السنوات المتتالية (كل سنة تُقفل ثم تبدأ التالية)}
        {--big : الوضع الكبير: 10 موظفين (مدير، 7 مبيعات، 2 مشتريات)، ~100 فاتورة بيع و~10 فواتير شراء يومياً}
        {--items=3000 : عدد الأصناف في الوضع الكبير (تُدخل بملف إكسل الرصيد الافتتاحي)}
        {--force : بدون سؤال التأكيد}';

    protected $description = 'محاكاة سنة كاملة لمحل هواتف (مبيعات، مشتريات، صيانة، ورديات، مرتبات، إقفال السنة) وقياس الأداء وفحص السلامة';

    public function handle(): int
    {
        // حماية: المحاكاة تمسح كل البيانات، فلا تعمل أبداً على الخادم الحقيقي أو بعد بدء العمل الرسمي
        if (app()->environment('production') || file_exists(storage_path('app/official.lock'))) {
            $this->error('ممنوع: هذه منظومة رسمية فيها بيانات حقيقية، والمحاكاة تمسح كل البيانات.');
            $this->line('المحاكاة تعمل فقط على نسخة تجريبية (مثل Laragon) لم يبدأ فيها العمل الرسمي.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('سيتم مسح كل البيانات في قاعدة البيانات الحالية وإنشاء بيانات تجريبية. هل تريد المتابعة؟')) {
            return self::FAILURE;
        }
        $years = max(1, (int) $this->option('years'));
        $year = (int) ($this->option('year') ?: now()->year - $years);
        if ($year + $years - 1 >= now()->year) {
            $this->error('السنة المحاكاة يجب أن تكون منتهية (قبل السنة الحالية) حتى يمكن إقفالها.');

            return self::FAILURE;
        }
        $this->info('تهيئة قاعدة بيانات جديدة ...');
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => 'BaseSeeder', '--force' => true]);
        \DB::connection()->disableQueryLog();

        $this->info($years > 1 ? "محاكاة السنوات {$year} حتى ".($year + $years - 1).' ...' : "محاكاة السنة {$year} ...");
        $sim = new ShopSimulator((int) $this->option('seed'));
        $sim->log = fn ($s) => $this->line($s);
        $r = $sim->run($year, (float) $this->option('scale'), (int) $this->option('every'), (int) $this->option('new-year-days'), $years, (bool) $this->option('big'), (int) $this->option('items'));

        $this->newLine();
        $this->info(sprintf('الزمن الكلي: %.1f ثانية', $r['seconds']));
        $rows = [];
        foreach ($r['stats'] as $name => $s) {
            $detail = collect($s['detail'])->map(fn ($n, $k) => "{$k}: {$n}")->implode('، ');
            $rows[] = [$name, number_format($s['n']), $s['err'] ? number_format($s['err']) : '', $s['n'] ? sprintf('%.1f', $s['ms'] / max(1, $s['n'] + $s['err'])) : '-', mb_substr($detail, 0, 90)];
        }
        $this->table(['العملية', 'نجحت', 'رُفضت', 'متوسط (ms)', 'تفصيل'], $rows);
        foreach ($r['stats'] as $name => $s) {
            foreach ($s['msgs'] as $msg => $n) {
                $this->line("  رفض «{$name}» ×{$n}: {$msg}");
            }
        }
        $this->table(['البيان', 'العدد'], collect($r['counts'])->map(fn ($v, $k) => [$k, number_format($v)])->values()->all());
        $passed = $r['reports']['__passed'];
        unset($r['reports']['__passed']);
        $this->table(['التقرير', 'الزمن (ms)'], collect($r['reports'])->map(fn ($v, $k) => [$k, sprintf('%.0f', $v['ms'])])->values()->all());
        foreach (app(\App\Services\Accounting\IntegrityChecker::class)->run() as $c) {
            $this->line(($c['ok'] ? '  ✓ ' : '  ✗ ').$c['title'].($c['ok'] ? '' : ' — '.implode(' | ', array_slice($c['details'], 0, 5))));
        }
        $passed ? $this->info('فحص السلامة: كل الفحوص ناجحة') : $this->error('فحص السلامة: توجد مشاكل');

        return $passed ? self::SUCCESS : self::FAILURE;
    }
}
