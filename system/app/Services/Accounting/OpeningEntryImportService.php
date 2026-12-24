<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Support\Money;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * القيد الافتتاحي من إكسل: أرصدة آخر المدة من المنظومة السابقة (ميزان المراجعة)
 * تُدخل دفعة واحدة: النقدية والمصارف وخزنة الدولار، العملاء، الموردون، الأصول، الالتزامات، رأس المال...
 * الفرق بين المدين والدائن (إن وُجد) يذهب لرأس المال (أو الحساب المختار في الإعدادات / شاشة الرفع).
 * المخزون لا يُدخل هنا: يُدخل من «استيراد الرصيد الافتتاحي للمخزون» حتى تتطابق الكميات مع القيمة.
 */
class OpeningEntryImportService
{
    public const COLUMNS = [
        'code' => 'رقم الحساب',
        'name' => 'اسم الحساب',
        'debit' => 'مدين (د.ل)',
        'credit' => 'دائن (د.ل)',
        'usd' => 'المبلغ بالدولار',
        'memo' => 'ملاحظة',
        'party' => 'نوع الطرف (عميل/مورد)',
        'phone' => 'الهاتف',
        'parent' => 'رقم الحساب الرئيسي (لحساب جديد)',
        'acquired' => 'تاريخ الشراء (للأصل)',
        'accum' => 'مجمع الإهلاك (للأصل)',
        'branch' => 'الفرع (للأصل)',
        'asset_rate' => 'نسبة الإهلاك % (لتصنيف أصول جديد)',
    ];

    /** أسماء أعمدة بديلة (قالب الأصول الثابتة) */
    public const ALIASES = [
        'name' => ['اسم الأصل'],
        'parent' => ['التصنيف', 'تصنيف الأصل'],
        'debit' => ['التكلفة', 'تكلفة الأصل'],
        'acquired' => ['تاريخ الشراء'],
        'accum' => ['مجمع الإهلاك'],
        'branch' => ['الفرع'],
        'asset_rate' => ['نسبة الإهلاك %', 'نسبة الإهلاك'],
    ];

    /** أعمدة قالب الأصول الثابتة بالترتيب */
    public const ASSET_COLUMNS = [
        'name' => 'اسم الأصل', 'parent' => 'التصنيف', 'branch' => 'الفرع', 'acquired' => 'تاريخ الشراء',
        'debit' => 'التكلفة', 'accum' => 'مجمع الإهلاك', 'asset_rate' => 'نسبة الإهلاك % (لتصنيف جديد فقط)', 'memo' => 'ملاحظة',
    ];

    public const PARTIES = ['عميل' => 'customer', 'مورد' => 'supplier', 'أصل' => 'asset', 'اصل' => 'asset', 'أصل ثابت' => 'asset', 'اصل ثابت' => 'asset'];

    public function __construct(private JournalService $journal) {}

    /** حسابات الحركة التي تقبل رصيداً افتتاحياً (عدا المخزون والحسابات الآلية) */
    public function accounts()
    {
        $all = Account::query()->get(['id', 'parent_id']);
        $inventory = Account::bySystemKey('inventory')->descendantIds($all);

        return Account::where('is_group', false)->where('is_active', true)->whereNotIn('id', $inventory)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['cogs', 'goods_in_transit']))->orderBy('code')->get();
    }

    public function template(string $path, string $scope = 'balance'): void
    {
        if ($scope === 'assets') {
            $this->assetTemplate($path);

            return;
        }
        $w = new Writer;
        $w->openToFile($path);
        $sheet = $w->getCurrentSheet();
        $sheet->setName('القيد الافتتاحي');
        $sheet->setSheetView(new SheetView(rightToLeft: true, freezeRow: 2));
        $sheet->setColumnWidth(14, 1);
        $sheet->setColumnWidth(40, 2);
        $sheet->setColumnWidth(16, 3, 4, 5);
        $sheet->setColumnWidth(30, 6);
        $sheet->setColumnWidth(18, 7, 8);
        $sheet->setColumnWidth(26, 9);
        $sheet->setColumnWidth(18, 10, 11, 12, 13);
        $all = Account::query()->get(['id', 'parent_id']);
        $customerIds = Account::bySystemKey('customers')->descendantIds($all);
        $supplierIds = array_merge(Account::bySystemKey('local_suppliers')->descendantIds($all), Account::bySystemKey('foreign_suppliers')->descendantIds($all));
        $w->addRow(Row::fromValuesWithStyle(array_values(self::COLUMNS), (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB')));
        $usdStyle = (new Style)->withBackgroundColor('FFF4D6');
        $assetAccounts = $this->assetCategoryAccounts();
        foreach ($this->accounts() as $a) {
            if ($scope === 'balance' && in_array($a->type, ['revenue', 'expense'], true)) {
                continue;
            }
            if (in_array($a->id, $assetAccounts, true)) {
                continue; // الأصول الثابتة: سطر لكل أصل (نوع الطرف «أصل»)
            }
            $party = in_array($a->id, $customerIds, true) ? 'عميل' : (in_array($a->id, $supplierIds, true) ? 'مورد' : null);
            $values = [$a->code, $a->name, null, null, null, $a->isForeign() ? 'حساب بالدولار: أدخل المبلغ بالدولار أيضاً' : null, $party, null, null, null, null, null, null];
            $w->addRow($a->isForeign() ? Row::fromValuesWithStyle($values, $usdStyle) : Row::fromValues($values));
        }
        $help = $w->addNewSheetAndMakeItCurrent();
        $help->setName('تعليمات');
        $help->setSheetView(new SheetView(rightToLeft: true));
        $help->setColumnWidth(120, 1);
        foreach ([
            'أدخل رصيد آخر المدة لكل حساب من المنظومة السابقة: في عمود المدين أو الدائن (وليس الاثنين). اترك الحسابات بلا رصيد فارغة.',
            'الأصول والمصروفات أرصدتها مدينة عادة، والالتزامات وحقوق الملكية والإيرادات دائنة.',
            'حسابات الدولار (خزنة الدولار، الموردون الخارجيون، العملاء بالدولار): أدخل المبلغ بالدولار وقيمته بالدينار بسعر التكلفة. إن تركت الدينار فارغاً يُحسب بسعر الصرف المدخل في الشاشة.',
            'يُطابق الحساب برقمه أولاً ثم باسمه.',
            'عميل أو مورد غير موجود في المنظومة: أضف سطراً في آخر الجدول، اترك رقم الحساب فارغاً، واكتب الاسم و«عميل» أو «مورد» في عمود نوع الطرف والهاتف (إلزامي). يُنشأ تلقائياً مع حسابه عند الترحيل.',
            'حساب جديد غير موجود في دليل الحسابات (مصرف، أصل، التزام، شريك...): أضف سطراً، اترك رقم الحساب فارغاً، اكتب اسمه، واكتب في عمود «رقم الحساب الرئيسي» رقم الحساب التجميعي الذي يندرج تحته (مثلاً رقم مجموعة المصارف). يُنشأ تلقائياً برقم تالٍ عند الترحيل. إن كان بالدولار اكتب المبلغ بالدولار فيُنشأ بالدولار.',
            'الأصول الثابتة (أثاث، ديكور، أجهزة، سيارات...): سطر لكل أصل. اترك رقم الحساب فارغاً، اكتب اسم الأصل، وفي نوع الطرف «أصل»، والتكلفة في عمود المدين، وفي «رقم الحساب الرئيسي» تصنيفه: اسمه (مثل: الأثاث والديكورات) أو رقم حسابه (مثل 1201)، ثم تاريخ الشراء، ومجمع الإهلاك حتى تاريخ القيد، والفرع.',
            'تصنيف أصول غير موجود: اكتب اسمه الجديد في «رقم الحساب الرئيسي» ونسبة إهلاكه السنوية في «نسبة الإهلاك %» فيُفتح له حساب أصل وحساب مجمع إهلاك تحت الأصول الثابتة. يُسجل كل أصل في سجل الأصول ويُحسب إهلاكه الشهري بعد تاريخ القيد.',
            'العميل مدين لنا (عمود المدين)، والمورد دائن لنا (عمود الدائن). إن كان حسابه بالدولار اكتب المبلغ بالدولار أيضاً فيُنشأ حسابه بالدولار.',
            'المخزون لا يُدخل هنا: استخدم «المخزون ← استيراد الرصيد الافتتاحي (إكسل)» حتى تتطابق الكميات مع القيمة. مقابله يذهب لنفس حساب الفرق (رأس المال افتراضياً).',
            'إذا لم يتوازن المدين والدائن يذهب الفرق إلى رأس المال مباشرة (أو الحساب الذي تختاره في شاشة الرفع)، دون حاجة لقيد تسوية.',
            'التاريخ المقترح: أول يوم في السنة المالية.',
        ] as $line) {
            $w->addRow(Row::fromValues([$line]));
        }
        $w->close();
    }

    public function parse(string $path, string $extension, ?string $rate): array
    {
        $reader = strtolower($extension) === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $raw = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $raw[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        if (! $raw) {
            throw new AccountingException('الملف فارغ.');
        }
        $header = array_map(fn ($h) => $this->clean((string) $h), array_shift($raw));
        $map = [];
        foreach (self::COLUMNS as $key => $title) {
            $idx = array_search($this->clean($title), $header, true);
            if ($idx === false) {
                // يقبل «مدين» و«دائن» دون (د.ل)
                $idx = array_search($this->clean(preg_replace('/\s*\(.*\)$/u', '', $title)), $header, true);
            }
            foreach (self::ALIASES[$key] ?? [] as $alias) {
                if ($idx === false) {
                    $idx = array_search($this->clean($alias), $header, true);
                }
            }
            if ($idx === false && $key === 'asset_rate') {
                $idx = array_search($this->clean(self::ASSET_COLUMNS['asset_rate']), $header, true);
            }
            if ($idx !== false) {
                $map[$key] = $idx;
            }
        }
        // قالب الأصول الثابتة: لا عمود «نوع الطرف» ولا «دائن» — كل سطر أصل
        $assetsOnly = ! isset($map['party']) && ! isset($map['code']) && isset($map['acquired']);
        foreach ($assetsOnly ? ['debit'] : ['debit', 'credit'] as $req) {
            if (! isset($map[$req])) {
                throw new AccountingException('عمود «'.self::COLUMNS[$req].'» غير موجود. استخدم القالب من نفس الشاشة.');
            }
        }
        if (! isset($map['code']) && ! isset($map['name'])) {
            throw new AccountingException('يجب وجود عمود رقم الحساب أو اسمه.');
        }
        $rate = $rate !== null && $rate !== '' && (float) $rate > 0 ? number_format((float) $rate, 4, '.', '') : null;

        $allowed = $this->accounts()->keyBy('id');
        $byCode = Account::pluck('id', 'code');
        $byName = Account::where('is_group', false)->get(['id', 'name'])->groupBy(fn ($a) => $this->clean($a->name));
        $inventory = Account::bySystemKey('inventory')->descendantIds();
        $allAcc = Account::query()->get(['id', 'parent_id']);
        $assetAccounts = $this->assetCategoryAccounts();
        $categories = \App\Models\AssetCategory::with('assetAccount')->where('is_active', true)->get();
        $branches = \App\Models\Branch::where('is_active', true)->orderBy('id')->get();
        $partyGroups = array_merge(...array_map(fn ($k) => Account::bySystemKey($k)?->descendantIds($allAcc) ?? [], ['customers', 'local_suppliers', 'foreign_suppliers']));
        $rows = [];
        $debit = 0;
        $credit = 0;
        foreach ($raw as $n => $cells) {
            $get = fn ($k) => isset($map[$k]) ? (($v = $cells[$map[$k]] ?? '') instanceof \DateTimeInterface ? $v->format('Y-m-d') : trim((string) $v)) : '';
            $r = ['row' => $n + 2, 'code' => $get('code'), 'name' => $get('name'), 'memo' => $get('memo')];
            $d = $this->number($get('debit'));
            $c = $this->number($get('credit'));
            $u = $this->number($get('usd'));
            if (! $d && ! $c && ! $u) {
                continue; // حساب بلا رصيد
            }
            $errors = [];
            if ($assetsOnly || (self::PARTIES[$this->clean($get('party'))] ?? self::PARTIES[$get('party')] ?? null) === 'asset') {
                $rows[] = $r = $this->assetRow($r, $get, $d, $c, $u, $categories, $branches);
                if (! $r['errors']) {
                    $debit += Money::toMinor($r['debit'] ?? 0);
                    $credit += Money::toMinor($r['credit'] ?? 0);
                }

                continue;
            }
            $id = $r['code'] !== '' ? ($byCode[$r['code']] ?? null) : null;
            if (! $id && $r['name'] !== '') {
                $matches = $byName[$this->clean($r['name'])] ?? collect();
                $id = $matches->count() === 1 ? $matches->first()->id : null;
                if ($matches->count() > 1) {
                    $errors[] = 'الاسم مكرر في دليل الحسابات، اكتب رقم الحساب';
                }
            }
            $account = $id ? Account::find($id) : null;
            $partyType = self::PARTIES[$this->clean($get('party'))] ?? self::PARTIES[$get('party')] ?? null;
            $create = null;
            $parentCode = $get('parent');
            if (! $account && ! $errors && ! $partyType && $r['name'] !== '' && $parentCode !== '') {
                // حساب جديد في دليل الحسابات تحت حساب تجميعي
                $parent = Account::where('code', $parentCode)->first();
                if (! $parent || ! $parent->is_group) {
                    $errors[] = "الحساب الرئيسي {$parentCode} غير موجود أو ليس تجميعياً";
                } elseif (in_array($parent->id, $inventory, true) || in_array($parent->system_key, ['inventory', 'customers', 'local_suppliers', 'foreign_suppliers'], true)
                    || in_array($parent->id, $partyGroups, true)) {
                    $errors[] = 'للعملاء والموردين اكتب «عميل» أو «مورد» في نوع الطرف، والمخزون من استيراد المخزون';
                } elseif ($parent->isForeign() && ! $u) {
                    $errors[] = 'الحساب الرئيسي بالدولار: أدخل المبلغ بالدولار';
                } else {
                    $create = ['type' => 'account', 'parent_id' => $parent->id, 'name' => $r['name'], 'currency' => $u ? 'USD' : null, 'acc_type' => $parent->type];
                    if ($u && ! $d && ! $c) {
                        if (! $rate) {
                            $errors[] = 'أدخل القيمة بالدينار أو سعر الصرف في الشاشة';
                        } else {
                            $base = (float) Money::multiply((string) $u, $rate);
                            in_array($parent->type, ['asset', 'expense'], true) ? $d = $base : $c = $base;
                        }
                    }
                }
            }
            if (! $account && ! $create && ! $errors && $partyType && $r['name'] !== '') {
                // طرف جديد يُنشأ مع حسابه عند الترحيل
                $create = ['type' => $partyType, 'name' => $r['name'], 'phone' => $get('phone'), 'currency' => $u ? 'USD' : 'LYD'];
                if ($create['phone'] === '') {
                    $errors[] = $partyType === 'customer' ? 'هاتف العميل الجديد إلزامي' : 'هاتف المورد الجديد إلزامي';
                }
            }
            if ($create && $create['type'] === 'account') {
                // عولج أعلاه
            } elseif ($create) {
                if ($u && ! $d && ! $c) {
                    if (! $rate) {
                        $errors[] = 'أدخل القيمة بالدينار أو سعر الصرف في الشاشة';
                    } else {
                        $base = (float) Money::multiply((string) $u, $rate);
                        $partyType === 'customer' ? $d = $base : $c = $base;
                    }
                }
            } elseif (! $account) {
                $errors[] = $errors ? null : ($partyType ? 'اكتب اسم العميل أو المورد' : 'الحساب غير موجود في دليل الحسابات (لطرف جديد اكتب «عميل» أو «مورد» في نوع الطرف، ولحساب جديد اكتب رقم الحساب الرئيسي)');
            } elseif ($account->is_group) {
                $errors[] = 'حساب تجميعي، اختر حساباً فرعياً';
            } elseif (in_array($account->id, $assetAccounts, true)) {
                $errors[] = 'حساب أصول ثابتة: أدخل كل أصل بسطر مستقل ونوع الطرف «أصل» حتى يُسجل في سجل الأصول ويُحسب إهلاكه';
            } elseif (in_array($account->id, $inventory, true)) {
                $errors[] = 'المخزون يُدخل من استيراد الرصيد الافتتاحي للمخزون';
            } elseif (! $allowed->has($account->id)) {
                $errors[] = 'الحساب موقوف أو آلي لا يقبل رصيداً افتتاحياً';
            }
            if (($d !== null && $d < 0) || ($c !== null && $c < 0) || ($u !== null && $u < 0)) {
                $errors[] = 'المبالغ يجب أن تكون موجبة';
            }
            if ($d && $c) {
                $errors[] = 'أدخل المدين أو الدائن وليس الاثنين';
            }
            $fx = null;
            if ($account && $account->isForeign()) {
                if (! $u) {
                    $errors[] = 'حساب بالدولار: أدخل المبلغ بالدولار';
                } elseif (! $d && ! $c) {
                    if (! $rate) {
                        $errors[] = 'أدخل القيمة بالدينار أو سعر الصرف في الشاشة';
                    } else {
                        // الاتجاه من طبيعة الحساب
                        $base = (float) Money::multiply((string) $u, $rate);
                        $account->isDebitNature() ? $d = $base : $c = $base;
                    }
                }
                $fx = $u;
            } elseif ($u && $account) {
                $errors[] = 'الحساب بالدينار، لا يُدخل له مبلغ بالدولار';
            }
            if ($create && ($d !== null && $d < 0 || $c !== null && $c < 0 || $u !== null && $u < 0)) {
                $errors[] = 'المبالغ يجب أن تكون موجبة';
            }
            if ($create && $u) {
                $fx = $u;
            }
            if ($create && $d && $c) {
                $errors[] = 'أدخل المدين أو الدائن وليس الاثنين';
            }
            $r += [
                'create' => $create,
                'account_id' => $account?->id, 'account_code' => $account?->code ?? ($create ? 'جديد' : null),
                'account_name' => $account?->name ?? ($create ? ($create['type'] === 'account' ? 'حساب جديد: ' : ($partyType === 'customer' ? 'عميل جديد: ' : 'مورد جديد: ')).$r['name'].($u ? ' ($)' : '') : null),
                'type' => $account?->type ?? ($create ? ($create['acc_type'] ?? ($partyType === 'customer' ? 'asset' : 'liability')) : null),
                'debit' => $d ? Money::normalize((string) $d) : null, 'credit' => $c ? Money::normalize((string) $c) : null,
                'usd' => $fx ? Money::normalize((string) $fx) : null, 'errors' => array_values(array_filter($errors)),
            ];
            if (! $r['errors']) {
                $debit += Money::toMinor($r['debit'] ?? 0);
                $credit += Money::toMinor($r['credit'] ?? 0);
            }
            $rows[] = $r;
        }
        if (! $rows) {
            throw new AccountingException('لا توجد أرصدة في الملف.');
        }
        // الحساب نفسه مرتين
        $dups = collect($rows)->whereNotNull('account_id')->groupBy('account_id')->filter(fn ($g) => $g->count() > 1)->keys()->all();
        foreach ($rows as &$r) {
            if ($r['account_id'] && in_array($r['account_id'], $dups, true)) {
                $r['errors'][] = 'الحساب مكرر في الملف';
            }
        }
        unset($r);
        $newDups = collect($rows)->whereNotNull('create')->filter(fn ($r) => $r['create']['type'] !== 'asset')->groupBy(fn ($r) => $r['create']['type'].'|'.$this->clean($r['name']))->filter(fn ($g) => $g->count() > 1)->keys()->all();
        foreach ($rows as &$r) {
            if ($r['create'] && in_array($r['create']['type'].'|'.$this->clean($r['name']), $newDups, true)) {
                $r['errors'][] = 'الطرف الجديد مكرر في الملف';
            }
        }
        unset($r);

        return ['rows' => $rows, 'errors' => count(array_filter($rows, fn ($r) => $r['errors'])), 'debit' => Money::fromMinor($debit),
            'credit' => Money::fromMinor($credit), 'difference' => Money::fromMinor($debit - $credit), 'rate' => $rate];
    }

    /** فحص يحتاج تاريخ القيد (يُعرض في المراجعة قبل الترحيل): أصل تاريخ شرائه بعد تاريخ القيد */
    public function checkDates(array $parsed, string $date): array
    {
        foreach ($parsed['rows'] as &$r) {
            $c = $r['create'] ?? null;
            if (($c['type'] ?? null) === 'asset' && ! empty($c['acquired']) && $c['acquired'] > $date && ! $r['errors']) {
                $r['errors'][] = "تاريخ الشراء {$c['acquired']} بعد تاريخ القيد {$date}. إن اشتُري الأصل بعد بداية السنة فأضفه من «الأصول الثابتة ← أصل جديد» بتاريخه وليس في القيد الافتتاحي، أو صحّح التاريخ (انتبه لترتيب اليوم والشهر).";
                $parsed['debit'] = Money::fromMinor(Money::toMinor($parsed['debit']) - Money::toMinor($r['debit'] ?? 0));
                $parsed['credit'] = Money::fromMinor(Money::toMinor($parsed['credit']) - Money::toMinor($r['credit'] ?? 0));
            }
        }
        unset($r);
        $parsed['difference'] = Money::fromMinor(Money::toMinor($parsed['debit']) - Money::toMinor($parsed['credit']));
        $parsed['errors'] = count(array_filter($parsed['rows'], fn ($r) => $r['errors']));

        return $parsed;
    }

    /** حسابات حقوق الملكية التي يمكن أن يُرحَّل لها فرق القيد (رأس المال افتراضياً) */
    public function diffAccounts()
    {
        return Account::where('type', 'equity')->where('is_group', false)->where('is_active', true)
            ->whereNotIn('system_key', ['current_year_pl', 'capital_reserve'])->orderBy('code')->get()
            ->reject(fn ($a) => $a->isForeign())->values();
    }

    public function defaultDiffAccount(): Account
    {
        return \App\Support\OpeningCounter::account();
    }

    /** $diffAccount: حساب الفرق (القيمة الدفترية للأصول وفرق باقي الأرصدة) — رأس المال افتراضياً */
    public function import(array $parsed, string $date, string $file, ?Account $diffAccount = null): JournalEntry
    {
        if ($parsed['errors'] > 0) {
            throw new AccountingException('صحّح الأخطاء في الملف أولاً.');
        }
        $diffAccount ??= $this->defaultDiffAccount();
        if (! $this->diffAccounts()->contains('id', $diffAccount->id)) {
            throw new AccountingException('حساب الفرق يجب أن يكون من حسابات حقوق الملكية.');
        }

        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->post($parsed, $date, $file, $diffAccount));
    }

    private function post(array $parsed, string $date, string $file, Account $diffAccount): JournalEntry
    {
        $lines = [];
        $created = 0;
        $newCategories = [];
        $assets = [];
        foreach ($parsed['rows'] as $r) {
            if (($r['create']['type'] ?? null) === 'asset') {
                // أصل ثابت: مدين حساب تصنيفه بالتكلفة / دائن مجمع الإهلاك، ويُسجل في سجل الأصول بعد الترحيل
                $c = $r['create'];
                $cat = $c['category_id'] ? \App\Models\AssetCategory::find($c['category_id'])
                    : ($newCategories[$this->clean($c['category_name'])] ??= app(\App\Services\Finance\FixedAssetService::class)->createCategory(['name' => $c['category_name'], 'rate' => $c['rate']]));
                $lines[] = ['account_id' => $cat->asset_account_id, 'debit' => $r['debit'], 'branch_id' => $c['branch_id'], 'memo' => "أصل: {$c['name']}"];
                if ($r['credit']) {
                    $lines[] = ['account_id' => $cat->accum_account_id, 'credit' => $r['credit'], 'branch_id' => $c['branch_id'], 'memo' => "مجمع إهلاك: {$c['name']}"];
                }
                if ($c['acquired'] > $date) {
                    throw new AccountingException("تاريخ شراء الأصل «{$c['name']}» بعد تاريخ القيد الافتتاحي.");
                }
                $assets[] = [$c, $cat, $r];
                $created++;

                continue;
            }
            if ($r['create'] ?? null) {
                $c = $r['create'];
                if ($c['type'] === 'account') {
                    $r['account_id'] = app(AccountService::class)->create(['parent_id' => $c['parent_id'], 'name' => $c['name'], 'currency_code' => $c['currency'],
                        'description' => 'أُنشئ من القيد الافتتاحي'])->id;
                } else {
                    $data = ['name' => $c['name'], 'phone' => $c['phone'], 'currency_code' => $c['currency'], 'notes' => 'أُنشئ من القيد الافتتاحي'];
                    $party = $c['type'] === 'customer' ? app(\App\Services\Sales\CustomerService::class)->create($data) : app(\App\Services\Purchasing\SupplierService::class)->create($data);
                    $r['account_id'] = $party->account_id;
                }
                $created++;
            }
            $line = ['account_id' => $r['account_id'], 'debit' => $r['debit'] ?? 0, 'credit' => $r['credit'] ?? 0, 'memo' => $r['memo'] ?: 'رصيد افتتاحي'];
            if ($r['usd']) {
                $base = Money::toMinor($r['debit'] ?? $r['credit']);
                $line += [($r['debit'] ? 'fx_debit' : 'fx_credit') => $r['usd'], 'fx_rate' => number_format($base / Money::toMinor($r['usd']), 4, '.', '')];
            }
            $lines[] = $line;
        }
        // الفرق: سطران منفصلان في نفس الحساب — القيمة الدفترية للأصول الثابتة، وفرق باقي الأرصدة
        // كل فرع يتوازن وحده: قيمة أصول كل فرع الدفترية في سطر رأس مال لنفس الفرع،
        // والحسابات بلا فرع تُنسب للفرع الرئيسي (وليس لفرع أول أصل في الملف)
        $diff = Money::toMinor($parsed['difference']);
        $assetNet = [];
        foreach ($parsed['rows'] as $r) {
            if (($r['create']['type'] ?? null) === 'asset') {
                $b = $r['create']['branch_id'];
                $assetNet[$b] = ($assetNet[$b] ?? 0) + Money::toMinor($r['debit'] ?? 0) - Money::toMinor($r['credit'] ?? 0);
            }
        }
        $branchNames = \App\Models\Branch::pluck('name', 'id');
        foreach ($assetNet as $b => $v) {
            if ($v !== 0) {
                $lines[] = ['account_id' => $diffAccount->id, ($v > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($v)), 'branch_id' => $b,
                    'memo' => 'القيمة الدفترية للأصول الثابتة (التكلفة − مجمع الإهلاك)'.(count($branchNames) > 1 ? ' — '.($branchNames[$b] ?? '') : '')];
            }
        }
        $rest = $diff - array_sum($assetNet);
        if ($rest !== 0) {
            $lines[] = ['account_id' => $diffAccount->id, ($rest > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($rest)), 'memo' => 'فرق الأرصدة الافتتاحية'];
        }
        $main = \App\Models\Branch::orderBy('id')->value('id');
        $entry = $this->journal->post(['entry_date' => $date, 'description' => "قيد افتتاحي — أرصدة أول المدة من ملف {$file}",
            'source_type' => 'opening', 'branch_id' => $main, 'lines' => $lines], ['exact' => true]);
        foreach ($assets as [$c, $cat, $r]) {
            $a = \App\Models\FixedAsset::create(['code' => \App\Models\FixedAsset::nextCode(), 'name' => $c['name'], 'asset_category_id' => $cat->id, 'branch_id' => $c['branch_id'],
                'acquired_at' => $c['acquired'], 'cost' => $r['debit'], 'salvage' => 0, 'accumulated' => $r['credit'] ?? 0,
                // مجمع الإهلاك المدخل حتى تاريخ القيد، فيبدأ الإهلاك بعده
                'depreciated_to' => $date, 'funding' => 'opening', 'journal_entry_id' => $entry->id, 'is_active' => true, 'notes' => 'من القيد الافتتاحي']);
            AuditLog::record('asset.create', "تسجيل الأصل {$a->code} {$a->name} من القيد الافتتاحي", $a, ['cost' => $a->cost]);
        }
        AuditLog::record('opening.import', "قيد افتتاحي من إكسل {$entry->number}", $entry, ['lines' => count($lines), 'new_parties' => $created]);

        return $entry;
    }

    /** حسابات الأصول الثابتة ومجمعات إهلاكها: تُدخل بسطر لكل أصل */
    /** قالب مستقل للأصول الثابتة: سطر لكل أصل، مع ورقة بالتصنيفات والفروع */
    private function assetTemplate(string $path): void
    {
        $w = new Writer;
        $w->openToFile($path);
        $sheet = $w->getCurrentSheet();
        $sheet->setName('الأصول الثابتة');
        $sheet->setSheetView(new SheetView(rightToLeft: true, freezeRow: 2));
        $sheet->setColumnWidth(36, 1);
        $sheet->setColumnWidth(28, 2);
        $sheet->setColumnWidth(18, 3, 4, 5, 6);
        $sheet->setColumnWidth(24, 7);
        $sheet->setColumnWidth(30, 8);
        $w->addRow(Row::fromValuesWithStyle(array_values(self::ASSET_COLUMNS), (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB')));
        $categories = \App\Models\AssetCategory::with('assetAccount')->where('is_active', true)->orderBy('id')->get();
        $branches = \App\Models\Branch::where('is_active', true)->orderBy('id')->get();
        // سطر مثال يُحذف أو يُستبدل (بلا تكلفة فلا يُقرأ)
        $w->addRow(Row::fromValuesWithStyle(['مثال: ديكور واجهة المحل (احذف هذا السطر)', $categories->first()?->name, $branches->first()?->name, '2023-01-15', null, null, null, 'التكلفة 24000 ومجمع الإهلاك 4800 مثلاً'],
            (new Style)->withFontItalic(true)->withFontColor('888888')));

        $ref = $w->addNewSheetAndMakeItCurrent();
        $ref->setName('التصنيفات والفروع');
        $ref->setSheetView(new SheetView(rightToLeft: true));
        $ref->setColumnWidth(34, 1);
        $ref->setColumnWidth(16, 2, 3);
        $ref->setColumnWidth(30, 4);
        $bold = (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB');
        $w->addRow(Row::fromValuesWithStyle(['التصنيف (انسخه كما هو)', 'رقم حسابه', 'نسبة الإهلاك %', 'مجمع إهلاكه'], $bold));
        foreach ($categories as $c) {
            $w->addRow(Row::fromValues([$c->name, $c->assetAccount?->code, (float) $c->rate, $c->accumAccount?->code]));
        }
        $w->addRow(Row::fromValues([]));
        $w->addRow(Row::fromValuesWithStyle(['الفرع (انسخه كما هو)', 'رمزه'], $bold));
        foreach ($branches as $b) {
            $w->addRow(Row::fromValues([$b->name, $b->code]));
        }

        $help = $w->addNewSheetAndMakeItCurrent();
        $help->setName('تعليمات');
        $help->setSheetView(new SheetView(rightToLeft: true));
        $help->setColumnWidth(120, 1);
        foreach ([
            'سطر لكل أصل. يُرفع الملف من «القيود ← قيد افتتاحي من إكسل» بتاريخ القيد الافتتاحي (أول يوم في السنة المالية).',
            'اسم الأصل: وصف واضح (مثل: ديكور الفرع الثاني، كاشير وطابعة، مكيف الفرع الرئيسي).',
            'التصنيف: انسخه من ورقة «التصنيفات والفروع» أو اكتب رقم حسابه (مثل 1201).',
            'تصنيف غير موجود (مثل: مصاريف التأسيس): اكتب اسمه الجديد واكتب «نسبة الإهلاك %» السنوية (مثلاً 20 = خمس سنوات). يُفتح له حساب أصل وحساب مجمع إهلاك تلقائياً.',
            'الفرع: اسمه أو رمزه. إن كان للمحل فرع واحد يمكن تركه فارغاً.',
            'تاريخ الشراء: بصيغة 2023-01-15 أو 15/01/2023. يجب أن يكون قبل تاريخ القيد.',
            'التكلفة: قيمة الشراء الأصلية بالدينار.',
            'مجمع الإهلاك: ما أُهلك من الأصل حتى تاريخ القيد (من المنظومة السابقة). أصل جديد لم يُهلك: اتركه فارغاً. يجب أن يكون أقل من التكلفة.',
            'الناتج: مدين حساب التصنيف بالتكلفة، ودائن مجمع إهلاكه بالمتراكم، والفرق (القيمة الدفترية) يذهب إلى رأس المال في سطر مستقل. ويُسجل كل أصل في سجل الأصول ويبدأ إهلاكه الشهري بعد تاريخ القيد.',
            'لا تُدخل هذه الأصول مرة أخرى من شاشة «أصل جديد»، ولا تكتب رصيداً إجمالياً على حسابات الأصول في قالب القيد الافتتاحي.',
            'يمكن رفع هذا الملف وحده، أو نسخ الأصول إلى قالب القيد الافتتاحي العام (نوع الطرف «أصل»).',
        ] as $line) {
            $w->addRow(Row::fromValues([$line]));
        }
        $w->close();
    }

    private function assetCategoryAccounts(): array
    {
        return \App\Models\AssetCategory::query()->get(['asset_account_id', 'accum_account_id'])
            ->flatMap(fn ($c) => [$c->asset_account_id, $c->accum_account_id])->map(fn ($id) => (int) $id)->all();
    }

    /** سطر أصل ثابت: التكلفة (مدين)، مجمع الإهلاك (دائن)، التصنيف، الفرع، تاريخ الشراء */
    private function assetRow(array $r, callable $get, ?float $d, ?float $c, ?float $u, $categories, $branches): array
    {
        $errors = [];
        $name = $r['name'];
        if ($name === '') {
            $errors[] = 'اكتب اسم الأصل';
        }
        if (! $d || $d <= 0) {
            $errors[] = 'اكتب تكلفة الأصل في عمود المدين';
        }
        if ($c) {
            $errors[] = 'الأصل لا يُدخل في الدائن: اكتب مجمع الإهلاك في عموده';
        }
        if ($u) {
            $errors[] = 'الأصول الثابتة بالدينار فقط';
        }
        $accum = $this->number($get('accum')) ?? 0.0;
        if ($accum < 0 || ($d && $accum >= $d)) {
            $errors[] = 'مجمع الإهلاك يجب أن يكون أقل من التكلفة';
        }
        $acquired = null;
        $raw = $get('acquired');
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
            $dt = \DateTime::createFromFormat('!'.$fmt, $raw);
            if ($dt && $dt->format($fmt) === $raw) {
                $acquired = $dt->format('Y-m-d');
                break;
            }
        }
        if (! $acquired && is_numeric($raw) && (int) $raw > 20000) {
            $acquired = \Illuminate\Support\Carbon::create(1899, 12, 30)->addDays((int) $raw)->toDateString(); // رقم تاريخ إكسل
        }
        if (! $acquired) {
            $errors[] = 'اكتب تاريخ الشراء مثل 2023-05-01 أو 01/05/2023';
        }
        // التصنيف: اسمه أو رقم حساب الأصل؛ غير الموجود يُنشأ إن كُتبت نسبة الإهلاك
        $catKey = $get('parent');
        $cat = $catKey === '' ? null : $categories->first(fn ($k) => $this->clean($k->name) === $this->clean($catKey) || $k->assetAccount?->code === $catKey);
        // «20» أو «20%» = عشرون في المئة. خلية إكسل بتنسيق نسبة مئوية تصل رقماً عشرياً (20% = 0.2) فتُحوّل
        $rate = $this->number(str_replace(['%', '٪'], '', $get('asset_rate')));
        if ($rate !== null && $rate > 0 && $rate < 1) {
            $rate = round($rate * 100, 4);
        }
        $newCat = null;
        if (! $cat) {
            if ($catKey === '' || is_numeric($catKey)) {
                $errors[] = 'اكتب تصنيف الأصل في «رقم الحساب الرئيسي»: '.$categories->pluck('name')->join('، ').' — أو اسم تصنيف جديد مع نسبة إهلاكه';
            } elseif (! $rate || $rate <= 0 || $rate > 100) {
                $errors[] = "التصنيف «{$catKey}» غير موجود: اكتب نسبة إهلاكه السنوية % لإنشائه";
            } else {
                $newCat = $catKey;
            }
        }
        $branchKey = $get('branch');
        $branch = $branchKey === '' ? ($branches->count() === 1 ? $branches->first() : null)
            : $branches->first(fn ($b) => $this->clean($b->name) === $this->clean($branchKey) || $b->code === $branchKey);
        if (! $branch) {
            $errors[] = $branchKey === '' ? 'اكتب فرع الأصل: '.$branches->pluck('name')->join('، ') : "الفرع «{$branchKey}» غير موجود";
        }

        return $r + [
            'create' => ['type' => 'asset', 'name' => $name, 'category_id' => $cat?->id, 'category_name' => $newCat, 'rate' => $rate,
                'branch_id' => $branch?->id, 'acquired' => $acquired],
            'account_id' => null, 'account_code' => $cat?->assetAccount?->code ?? 'جديد',
            'account_name' => 'أصل: '.$name.' — '.($cat?->name ?? ($newCat ? "تصنيف جديد {$newCat} ({$rate}%)" : '؟')).' — '.($branch?->name ?? '؟')
                .($acquired ? ' — شراء '.$acquired : ''),
            'type' => 'asset',
            'debit' => $d ? Money::normalize((string) $d) : null, 'credit' => $accum > 0 ? Money::normalize((string) $accum) : null,
            'usd' => null, 'errors' => $errors,
        ];
    }

    private function number(string $v): ?float
    {
        $v = str_replace(['٫', '،', ',', ' ', "\u{00A0}"], ['.', '', '', '', ''], strtr(trim($v), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));

        return $v !== '' && is_numeric($v) ? (float) $v : null;
    }

    private function clean(string $s): string
    {
        return preg_replace('/\s+/u', ' ', trim(str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $s)));
    }
}
