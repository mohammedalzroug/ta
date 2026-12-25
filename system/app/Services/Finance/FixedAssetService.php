<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\AuditLog;
use App\Models\DepreciationRun;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\Accounting\AccountService;
use App\Services\Accounting\JournalService;
use App\Services\NumberSequence;
use App\Services\Purchasing\TreasuryService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * الأصول الثابتة والإهلاك بطريقة القسط الثابت:
 *  الإهلاك السنوي = (التكلفة − الخردة) × نسبة التصنيف، ويُحتسب بالأيام من آخر إهلاك حتى تاريخ نهاية الفترة.
 *  قيد واحد لكل الأصول: مدين مصروف الإهلاك / دائن مجمع إهلاك كل تصنيف.
 *  المصروف يظهر في قائمة الدخل، والمجمع يُطرح من الأصول في الميزانية.
 */
class FixedAssetService
{
    public function __construct(private JournalService $journal, private AccountService $accounts, private TreasuryService $treasury) {}

    /** تصنيف جديد: يُنشأ له حساب أصل وحساب مجمع إهلاك تحت «الأصول الثابتة» (أو يُستخدم حساب أصل قائم) */
    public function createCategory(array $data): AssetCategory
    {
        return DB::transaction(function () use ($data) {
            $group = Account::bySystemKey('fixed_assets');
            $asset = ! empty($data['asset_account_id']) ? Account::findOrFail($data['asset_account_id'])
                : $this->accounts->create(['parent_id' => $group->id, 'name' => $data['name'], 'is_system' => false, 'allow_manual' => true]);
            $accum = $this->accounts->create(['parent_id' => $group->id, 'name' => 'مجمع إهلاك '.$data['name'], 'is_system' => false, 'allow_manual' => false]);
            $c = AssetCategory::create(['name' => $data['name'], 'rate' => $data['rate'], 'asset_account_id' => $asset->id, 'accum_account_id' => $accum->id, 'is_active' => true]);
            AuditLog::record('asset_category.create', "تصنيف أصول {$c->name} بنسبة {$c->rate}%", $c);

            return $c;
        });
    }

    public function updateCategory(AssetCategory $c, array $data): AssetCategory
    {
        $c->update(['name' => $data['name'], 'rate' => $data['rate'], 'is_active' => (bool) ($data['is_active'] ?? true)]);
        AuditLog::record('asset_category.update', "تعديل تصنيف الأصول {$c->name}: {$c->rate}%", $c);

        return $c;
    }

    /**
     * @param array{name:string, asset_category_id:int, branch_id?:int|null, acquired_at:string, cost:mixed, salvage?:mixed,
     *   funding:string, money_account_id?:int|null, entry_date?:string|null, opening_accumulated?:mixed, notes?:string|null} $data
     */
    public function register(array $data, User $user): FixedAsset
    {
        $cat = AssetCategory::where('is_active', true)->findOrFail($data['asset_category_id']);
        $cost = Money::toMinor($data['cost'] ?? 0);
        $salvage = Money::toMinor($data['salvage'] ?? 0);
        $accum = Money::toMinor($data['opening_accumulated'] ?? 0);
        if ($cost <= 0 || $salvage < 0 || $salvage >= $cost) {
            throw new AccountingException('أدخل تكلفة الأصل، وقيمة الخردة أقل من التكلفة.');
        }
        $funding = $data['funding'] ?? '';
        if (! isset(FixedAsset::FUNDING[$funding])) {
            throw new AccountingException('اختر طريقة تسجيل الأصل.');
        }
        if ($funding !== 'opening') {
            $accum = 0;
        }
        if ($accum > $cost - $salvage) {
            throw new AccountingException('مجمع الإهلاك السابق أكبر من القيمة القابلة للإهلاك.');
        }
        $acquired = Carbon::parse($data['acquired_at'])->toDateString();
        $entryDate = $funding === 'cash' ? $acquired : Carbon::parse($data['entry_date'] ?? now())->toDateString();
        $money = $funding === 'cash' ? $this->treasury->assertMoneyAccount($data['money_account_id'] ?? null, $user, 'LYD') : null;
        if ($funding !== 'existing') {
            $this->journal->assertDateIsOpen($entryDate);
        }

        return DB::transaction(function () use ($data, $cat, $cost, $salvage, $accum, $funding, $acquired, $entryDate, $money, $user) {
            $a = FixedAsset::create([
                'code' => FixedAsset::nextCode(), 'name' => $data['name'], 'asset_category_id' => $cat->id, 'branch_id' => $data['branch_id'] ?? $user->branch_id,
                'acquired_at' => $acquired, 'cost' => Money::fromMinor($cost), 'salvage' => Money::fromMinor($salvage), 'accumulated' => Money::fromMinor($accum),
                // بلا مجمع سابق: الإهلاك يُحتسب من تاريخ الاقتناء عند ترحيل إهلاك الفترة (قيد نهاية السنة)
                'depreciated_to' => $accum > 0 ? $entryDate : null, 'funding' => $funding, 'notes' => $data['notes'] ?? null,
            ]);
            $lines = match ($funding) {
                'cash' => [['account_id' => $cat->asset_account_id, 'debit' => $a->cost], ['account' => $money, 'credit' => $a->cost]],
                'opening' => array_merge([['account_id' => $cat->asset_account_id, 'debit' => $a->cost], ['account' => \App\Support\OpeningCounter::key(), 'credit' => $a->cost]],
                    $accum > 0 ? [['account' => \App\Support\OpeningCounter::key(), 'debit' => $a->accumulated], ['account_id' => $cat->accum_account_id, 'credit' => $a->accumulated]] : []),
                default => [],
            };
            if ($lines) {
                $entry = $this->journal->post(['entry_date' => $entryDate, 'description' => "تسجيل الأصل {$a->code} {$a->name}", 'reference' => $a->code,
                    'branch_id' => $a->branch_id, 'source_type' => 'fixed_asset', 'source_id' => $a->id, 'lines' => $lines], ['exact' => true]);
                $a->update(['journal_entry_id' => $entry->id]);
            }
            AuditLog::record('asset.create', "تسجيل الأصل {$a->code} {$a->name}", $a, ['cost' => $a->cost]);

            return $a;
        });
    }

    /** هل دخل الأصل في ترحيل إهلاك؟ (بعده لا يُعدّل مجمعه السابق) */
    public function wasDepreciated(FixedAsset $a): bool
    {
        return DepreciationRun::query()->get(['lines'])->contains(fn ($r) => collect($r->lines)->contains(fn ($l) => (int) ($l['asset_id'] ?? 0) === $a->id));
    }

    /**
     * مجمع إهلاك سابق لأصل قائم أُدخل بدونه: المجموع حتى تاريخ قيده الافتتاحي.
     * القيد بتاريخ قيد الأصل: مدين مقابل الأرصدة الافتتاحية (رأس المال) / دائن مجمع إهلاك التصنيف.
     */
    public function setOpeningAccumulated(FixedAsset $a, string $total, User $user): FixedAsset
    {
        if ($a->funding !== 'opening') {
            throw new AccountingException('مجمع الإهلاك السابق للأصول القائمة (الرصيد الافتتاحي) فقط. الأصل المشترى الآن يُهلك من تاريخ شرائه.');
        }
        if ($this->wasDepreciated($a)) {
            throw new AccountingException('دخل الأصل في ترحيل إهلاك. ألغِ ترحيل الإهلاك أولاً ثم عدّل المجمع السابق.');
        }
        $new = Money::toMinor($total);
        $old = Money::toMinor($a->accumulated);
        $max = Money::toMinor($a->cost) - Money::toMinor($a->salvage);
        if ($new <= $old) {
            throw new AccountingException('أدخل مجمع الإهلاك الكامل حتى تاريخ القيد (أكبر من المسجّل حالياً '.amount($a->accumulated).').');
        }
        if ($new > $max) {
            throw new AccountingException('مجمع الإهلاك أكبر من القيمة القابلة للإهلاك ('.amount(Money::fromMinor($max)).').');
        }
        $a->loadMissing('category');
        $date = $a->journalEntry?->entry_date?->toDateString() ?? $a->depreciated_to?->toDateString() ?? $a->acquired_at->toDateString();
        $this->journal->assertDateIsOpen($date);
        $delta = Money::fromMinor($new - $old);

        return DB::transaction(function () use ($a, $date, $delta, $new, $user) {
            $this->journal->post(['entry_date' => $date, 'description' => "مجمع إهلاك سابق للأصل {$a->code} {$a->name}", 'reference' => $a->code,
                'branch_id' => $a->branch_id, 'source_type' => 'fixed_asset', 'source_id' => $a->id, 'lines' => [
                    ['account' => \App\Support\OpeningCounter::key(), 'debit' => $delta, 'memo' => 'مجمع إهلاك ما قبل بدء المنظومة'],
                    ['account_id' => $a->category->accum_account_id, 'credit' => $delta, 'memo' => $a->name],
                ]], ['exact' => true]);
            $a->update(['accumulated' => Money::fromMinor($new), 'depreciated_to' => $date]);
            AuditLog::record('asset.opening_accum', "مجمع إهلاك سابق للأصل {$a->code}: ".amount($a->accumulated), $a, ['added' => $delta]);

            return $a;
        });
    }

    /** احتساب إهلاك كل أصل حتى تاريخ نهاية الفترة (بالأيام) */
    public function preview(string $to): array
    {
        $to = Carbon::parse($to)->startOfDay();
        $rows = [];
        foreach (FixedAsset::with('category')->where('is_active', true)->whereDate('acquired_at', '<=', $to)->orderBy('code')->get() as $a) {
            $from = $a->depreciated_to ? $a->depreciated_to->copy()->addDay() : $a->acquired_at->copy();
            if ($from->gt($to)) {
                continue;
            }
            $base = Money::toMinor($a->cost) - Money::toMinor($a->salvage);
            $left = $base - Money::toMinor($a->accumulated);
            if ($left <= 0) {
                continue;
            }
            $days = $from->diffInDays($to) + 1;
            $amount = min($left, (int) round($base * (float) $a->category->rate / 100 * $days / 365));
            if ($amount <= 0) {
                continue;
            }
            $rows[] = ['asset' => $a, 'from' => $from->toDateString(), 'days' => $days, 'amount' => $amount, 'fully' => $amount === $left];
        }

        return $rows;
    }

    public function run(string $to, User $user): DepreciationRun
    {
        $to = Carbon::parse($to)->toDateString();
        $year = $this->journal->assertDateIsOpen($to);
        $rows = $this->preview($to);
        if (! $rows) {
            throw new AccountingException('لا يوجد إهلاك مستحق حتى هذا التاريخ.');
        }

        return DB::transaction(function () use ($to, $year, $rows, $user) {
            $total = array_sum(array_column($rows, 'amount'));
            $byCat = [];
            foreach ($rows as $r) {
                $cid = $r['asset']->asset_category_id;
                $byCat[$cid] = ($byCat[$cid] ?? 0) + $r['amount'];
            }
            $run = DepreciationRun::create([
                'number' => sprintf('DEP-%s-%04d', $year->start_date->format('Y'), NumberSequence::next("depreciation.{$year->id}")),
                'run_date' => $to, 'total' => Money::fromMinor($total), 'created_by' => $user->id,
                'lines' => array_map(fn ($r) => ['asset_id' => $r['asset']->id, 'code' => $r['asset']->code, 'name' => $r['asset']->name, 'from' => $r['from'], 'days' => $r['days'],
                    'amount' => Money::fromMinor($r['amount']), 'prev_to' => $r['asset']->depreciated_to?->toDateString()], $rows),
            ]);
            $lines = [['account' => 'exp_depreciation', 'debit' => Money::fromMinor($total), 'memo' => 'إهلاك الأصول الثابتة حتى '.$to]];
            foreach ($byCat as $cid => $amt) {
                $cat = AssetCategory::find($cid);
                $lines[] = ['account_id' => $cat->accum_account_id, 'credit' => Money::fromMinor($amt), 'memo' => $cat->name];
            }
            $entry = $this->journal->post(['entry_date' => $to, 'description' => "قيد إهلاك الأصول الثابتة {$run->number} حتى {$to}", 'reference' => $run->number,
                'source_type' => 'depreciation', 'source_id' => $run->id, 'lines' => $lines], ['exact' => true]);
            $run->update(['journal_entry_id' => $entry->id]);
            foreach ($rows as $r) {
                $r['asset']->update(['accumulated' => Money::fromMinor(Money::toMinor($r['asset']->accumulated) + $r['amount']), 'depreciated_to' => $to]);
            }
            AuditLog::record('depreciation.run', "إهلاك الأصول حتى {$to}", $run, ['total' => $run->total]);

            return $run;
        });
    }

    /** إلغاء آخر قيد إهلاك (بقيد عكسي) وإرجاع الأصول لحالتها السابقة */
    public function cancelLast(DepreciationRun $run, User $user): void
    {
        if (DepreciationRun::where('id', '>', $run->id)->exists()) {
            throw new AccountingException('يُلغى آخر قيد إهلاك فقط.');
        }
        $this->journal->assertDateIsOpen($run->run_date->toDateString());
        DB::transaction(function () use ($run) {
            $this->journal->reverse($run->journalEntry, $run->run_date->toDateString(), 'إلغاء قيد الإهلاك');
            foreach ($run->lines as $l) {
                $a = FixedAsset::find($l['asset_id']);
                $a?->update(['accumulated' => Money::fromMinor(Money::toMinor($a->accumulated) - Money::toMinor($l['amount'])), 'depreciated_to' => $l['prev_to']]);
            }
            AuditLog::record('depreciation.cancel', "إلغاء قيد الإهلاك {$run->number}", $run);
            $run->delete();
        });
    }

    /** تصنيفات افتراضية (النسب قابلة للتعديل من الإعدادات — راجعها مع اللائحة التنفيذية لقانون ضرائب الدخل) */
    public function seedDefaults(): void
    {
        if (AssetCategory::exists()) {
            return;
        }
        $furniture = Account::bySystemKey('fa_furniture');
        $equipment = Account::bySystemKey('fa_equipment');
        foreach ([
            ['الأثاث والديكورات', 10, $furniture?->id],
            ['الأجهزة والمعدات', 15, $equipment?->id],
            ['أجهزة الحاسوب والبرمجيات', 25, null],
            ['وسائل النقل', 20, null],
            ['المباني والإنشاءات', 4, null],
        ] as [$name, $rate, $acc]) {
            $this->createCategory(['name' => $name, 'rate' => $rate, 'asset_account_id' => $acc]);
        }
    }
}
