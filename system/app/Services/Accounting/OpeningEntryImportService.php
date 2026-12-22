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
 * الفرق بين المدين والدائن (إن وُجد) يذهب لحساب «الأرصدة الافتتاحية».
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
    ];

    public const PARTIES = ['عميل' => 'customer', 'مورد' => 'supplier'];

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
        $all = Account::query()->get(['id', 'parent_id']);
        $customerIds = Account::bySystemKey('customers')->descendantIds($all);
        $supplierIds = array_merge(Account::bySystemKey('local_suppliers')->descendantIds($all), Account::bySystemKey('foreign_suppliers')->descendantIds($all));
        $w->addRow(Row::fromValuesWithStyle(array_values(self::COLUMNS), (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB')));
        $usdStyle = (new Style)->withBackgroundColor('FFF4D6');
        foreach ($this->accounts() as $a) {
            if ($scope === 'balance' && in_array($a->type, ['revenue', 'expense'], true)) {
                continue;
            }
            $party = in_array($a->id, $customerIds, true) ? 'عميل' : (in_array($a->id, $supplierIds, true) ? 'مورد' : null);
            $values = [$a->code, $a->name, null, null, null, $a->isForeign() ? 'حساب بالدولار: أدخل المبلغ بالدولار أيضاً' : null, $party, null, null];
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
            'العميل مدين لنا (عمود المدين)، والمورد دائن لنا (عمود الدائن). إن كان حسابه بالدولار اكتب المبلغ بالدولار أيضاً فيُنشأ حسابه بالدولار.',
            'المخزون لا يُدخل هنا: استخدم «المخزون ← استيراد الرصيد الافتتاحي (إكسل)» حتى تتطابق الكميات مع القيمة. مقابله يذهب لحساب «الأرصدة الافتتاحية» أيضاً.',
            'إذا لم يتوازن المدين والدائن يذهب الفرق إلى «الأرصدة الافتتاحية». بعد إدخال المخزون يجب أن يصبح رصيده صفراً أو يُقفل إلى رأس المال.',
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
            if ($idx !== false) {
                $map[$key] = $idx;
            }
        }
        foreach (['debit', 'credit'] as $req) {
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
        $partyGroups = array_merge(...array_map(fn ($k) => Account::bySystemKey($k)?->descendantIds($allAcc) ?? [], ['customers', 'local_suppliers', 'foreign_suppliers']));
        $rows = [];
        $debit = 0;
        $credit = 0;
        foreach ($raw as $n => $cells) {
            $get = fn ($k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $r = ['row' => $n + 2, 'code' => $get('code'), 'name' => $get('name'), 'memo' => $get('memo')];
            $d = $this->number($get('debit'));
            $c = $this->number($get('credit'));
            $u = $this->number($get('usd'));
            if (! $d && ! $c && ! $u) {
                continue; // حساب بلا رصيد
            }
            $errors = [];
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
        $newDups = collect($rows)->whereNotNull('create')->groupBy(fn ($r) => $r['create']['type'].'|'.$this->clean($r['name']))->filter(fn ($g) => $g->count() > 1)->keys()->all();
        foreach ($rows as &$r) {
            if ($r['create'] && in_array($r['create']['type'].'|'.$this->clean($r['name']), $newDups, true)) {
                $r['errors'][] = 'الطرف الجديد مكرر في الملف';
            }
        }
        unset($r);

        return ['rows' => $rows, 'errors' => count(array_filter($rows, fn ($r) => $r['errors'])), 'debit' => Money::fromMinor($debit),
            'credit' => Money::fromMinor($credit), 'difference' => Money::fromMinor($debit - $credit), 'rate' => $rate];
    }

    public function import(array $parsed, string $date, string $file): JournalEntry
    {
        if ($parsed['errors'] > 0) {
            throw new AccountingException('صحّح الأخطاء في الملف أولاً.');
        }
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->post($parsed, $date, $file));
    }

    private function post(array $parsed, string $date, string $file): JournalEntry
    {
        $lines = [];
        $created = 0;
        foreach ($parsed['rows'] as $r) {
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
        $diff = Money::toMinor($parsed['difference']);
        if ($diff !== 0) {
            $lines[] = ['account' => 'opening_balances', ($diff > 0 ? 'credit' : 'debit') => Money::fromMinor(abs($diff)), 'memo' => 'فرق الأرصدة الافتتاحية'];
        }
        $entry = $this->journal->post(['entry_date' => $date, 'description' => "قيد افتتاحي — أرصدة أول المدة من ملف {$file}",
            'source_type' => 'opening', 'lines' => $lines], ['exact' => true]);
        AuditLog::record('opening.import', "قيد افتتاحي من إكسل {$entry->number}", $entry, ['lines' => count($lines), 'new_parties' => $created]);

        return $entry;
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
