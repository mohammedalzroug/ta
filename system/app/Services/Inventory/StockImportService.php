<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\ItemCategory;
use App\Models\StockDocument;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * استيراد الرصيد الافتتاحي للمخزون من ملف إكسل (عند الانتقال من منظومة أخرى):
 *  كل سطر صنف بكميته وتكلفة الوحدة. الصنف يُطابق بالكود ثم الباركود ثم الاسم،
 *  وغير الموجود يُنشأ (مع قسمه) إذا سُمح بذلك. الترحيل مستند «رصيد افتتاحي» واحد:
 *  مدين المخزون / دائن الأرصدة الافتتاحية — بدون فواتير مشتريات.
 */
class StockImportService
{
    /** [المفتاح => عنوان العمود في القالب] */
    public const COLUMNS = [
        'code' => 'كود الصنف',
        'name' => 'اسم الصنف',
        'category' => 'القسم',
        'barcode' => 'الباركود',
        'unit' => 'الوحدة',
        'qty' => 'الكمية',
        'unit_cost' => 'تكلفة الوحدة',
        'sale_price' => 'سعر البيع',
        'wholesale_price' => 'سعر الجملة',
        'imei' => 'IMEI (اختياري)',
        'warranty' => 'الضمان بالأشهر (اختياري)',
    ];

    public function __construct(private StockDocumentService $documents) {}

    /** قالب الإكسل؛ مع الأصناف الحالية إن طُلب (تُكتب الكمية والتكلفة فقط) */
    public function template(string $path, bool $withItems): void
    {
        $w = new Writer;
        $w->openToFile($path);
        $sheet = $w->getCurrentSheet();
        $sheet->setName('الرصيد الافتتاحي');
        $sheet->setSheetView(new SheetView(rightToLeft: true, freezeRow: 2));
        $sheet->setColumnWidth(14, 1, 4, 5, 6, 7, 8, 9);
        $sheet->setColumnWidth(36, 2);
        $sheet->setColumnWidth(18, 3, 10);
        $head = (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB');
        $w->addRow(Row::fromValuesWithStyle(array_values(self::COLUMNS), $head));
        if ($withItems) {
            foreach (Item::with('category')->where('is_active', true)->orderBy('category_id')->orderBy('name')->get() as $i) {
                $w->addRow(Row::fromValues([$i->code, $i->name, $i->category->name, $i->barcode, $i->unit, null, $i->last_cost !== null ? (float) $i->last_cost : null,
                    (float) $i->sale_price, $i->wholesale_price !== null ? (float) $i->wholesale_price : null, null,
                    $i->hasWarranty() && $i->warranty_unit === 'month' ? $i->warranty_period : null]));
            }
        } else {
            $w->addRow(Row::fromValues(['', 'مثال: سامسونج A15 — 128GB أسود', 'هواتف ذكية', '8806095300001', 'قطعة', 5, 940, 1150, 1080, '', 12]));
            $w->addRow(Row::fromValues(['', 'مثال: شاحن سريع 25W', 'شواحن وكوابل', '', 'قطعة', 30, 22.5, 45, 35, '', '']));
        }
        $help = $w->addNewSheetAndMakeItCurrent();
        $help->setName('تعليمات');
        $help->setSheetView(new SheetView(rightToLeft: true));
        $help->setColumnWidth(110, 1);
        foreach ([
            'سطر لكل صنف. الأعمدة المطلوبة: اسم الصنف (أو الكود/الباركود لصنف موجود)، الكمية، تكلفة الوحدة بالدينار.',
            'الصنف يُبحث عنه بالكود ثم الباركود ثم الاسم. غير الموجود يُنشأ صنفاً جديداً بقسمه وأسعاره إذا اخترت ذلك في الشاشة.',
            'الباركود: اكتبه لكل صنف لتتعرف عليه المنظومة عند المسح في البيع دون إدخاله يدوياً. الصنف الموجود بلا باركود يُضاف له باركود الملف تلقائياً، وإن كان له باركود آخر يُضاف كباركود إضافي.',
            'اجعل عمود الباركود بتنسيق «نص» في الإكسل حتى لا تضيع الأصفار في بدايته أو يتحول لرقم علمي (E+12).',
            'الضمان بالأشهر (اختياري): للهواتف مثلاً 12. يُحفظ في بطاقة الصنف ويظهر في فاتورة البيع وقائمة الضمانات.',
            'القسم غير الموجود يُنشأ تلقائياً. الوحدة الافتراضية: قطعة.',
            'الكمية رقم صحيح أكبر من صفر. الأسطر بكمية فارغة أو صفر تُتجاهل.',
            'تكلفة الوحدة: التكلفة الفعلية من المنظومة السابقة (وليس سعر البيع). هي أساس تقييم المخزون وتكلفة المبيعات.',
            'إذا تكرر الصنف في أكثر من سطر تُجمع كمياته بمتوسط تكلفتها.',
            'IMEI اختياري للهواتف: يمكن كتابة أكثر من رقم مفصولة بفاصلة.',
            'كل ملف لمستودع واحد يُختار في الشاشة. لفرعين ارفع ملفاً لكل مستودع.',
            'احذف أسطر الأمثلة قبل الرفع.',
        ] as $line) {
            $w->addRow(Row::fromValues([$line]));
        }
        $w->close();
    }

    /** قراءة الملف وفحص كل سطر دون ترحيل */
    public function parse(string $path, string $extension, bool $createItems): array
    {
        $reader = strtolower($extension) === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $raw = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $raw[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $row->toArray());
            }
            break; // الورقة الأولى فقط
        }
        $reader->close();
        if (! $raw) {
            throw new AccountingException('الملف فارغ.');
        }

        // ربط الأعمدة بعناوينها (يقبل ترتيباً مختلفاً)
        $header = array_map(fn ($h) => $this->clean((string) $h), array_shift($raw));
        $map = [];
        foreach (self::COLUMNS as $key => $title) {
            $idx = array_search($this->clean($title), $header, true);
            if ($idx === false && $key === 'imei') {
                $idx = array_search('IMEI', $header, true);
            }
            if ($idx !== false) {
                $map[$key] = $idx;
            }
        }
        foreach (['qty', 'unit_cost'] as $req) {
            if (! isset($map[$req])) {
                throw new AccountingException('عمود «'.self::COLUMNS[$req].'» غير موجود. استخدم القالب من نفس الشاشة.');
            }
        }
        if (! isset($map['name']) && ! isset($map['code']) && ! isset($map['barcode'])) {
            throw new AccountingException('يجب وجود عمود اسم الصنف أو الكود أو الباركود.');
        }

        $byCode = Item::pluck('id', 'code');
        $byBarcode = Item::whereNotNull('barcode')->pluck('id', 'barcode')->union(ItemBarcode::pluck('item_id', 'barcode'));
        $byName = Item::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [$this->clean($n) => $id]);
        $items = Item::with('category')->get()->keyBy('id');
        $rows = [];
        $newKeys = [];
        foreach ($raw as $n => $cells) {
            $get = fn ($k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $r = ['row' => $n + 2];
            foreach (array_keys(self::COLUMNS) as $k) {
                $r[$k] = $get($k);
            }
            $r['barcode'] = $this->barcode($map, $cells);
            if (implode('', array_intersect_key($r, self::COLUMNS)) === '') {
                continue; // سطر فارغ
            }
            $errors = [];
            $qty = $this->number($r['qty']);
            if ($qty === null || $qty == 0) {
                continue; // بدون كمية: لا رصيد
            }
            if ($qty < 0 || floor($qty) != $qty) {
                $errors[] = 'الكمية يجب أن تكون عدداً صحيحاً موجباً';
            }
            $cost = $this->number($r['unit_cost']);
            if ($cost === null || $cost < 0) {
                $errors[] = 'تكلفة الوحدة مطلوبة ولا تكون سالبة';
            }
            foreach (['sale_price', 'wholesale_price'] as $p) {
                if ($r[$p] !== '' && (($v = $this->number($r[$p])) === null || $v < 0)) {
                    $errors[] = self::COLUMNS[$p].' غير صحيح';
                }
            }
            $id = ($r['code'] !== '' ? ($byCode[$r['code']] ?? null) : null)
                ?? ($r['barcode'] !== '' ? ($byBarcode[$r['barcode']] ?? null) : null)
                ?? ($r['name'] !== '' ? ($byName[$this->clean($r['name'])] ?? null) : null);
            $status = $id ? 'existing' : 'new';
            if ($id && $r['barcode'] !== '' && isset($byBarcode[$r['barcode']]) && (int) $byBarcode[$r['barcode']] !== (int) $id) {
                $errors[] = 'الباركود '.$r['barcode'].' مسجل لصنف آخر: '.$items[$byBarcode[$r['barcode']]]->name;
            }
            if ($r['warranty'] !== '' && (($wv = $this->number($r['warranty'])) === null || $wv < 0 || $wv > 120 || floor($wv) != $wv)) {
                $errors[] = 'الضمان عدد أشهر صحيح (0 إلى 120)';
            }
            if (! $id) {
                if (! $createItems) {
                    $errors[] = 'الصنف غير موجود في المنظومة';
                } elseif ($r['name'] === '') {
                    $errors[] = 'اسم الصنف مطلوب لإنشاء صنف جديد';
                } else {
                    if ($r['code'] !== '' && mb_strlen($r['code']) > 30) {
                        $errors[] = 'الكود أطول من 30 حرفاً';
                    }
                    if ($r['barcode'] !== '' && mb_strlen($r['barcode']) > 64) {
                        $errors[] = 'الباركود أطول من 64 حرفاً';
                    }
                    $key = $r['code'] !== '' ? 'c:'.$r['code'] : 'n:'.$this->clean($r['name']);
                    if ($r['barcode'] !== '' && isset($newKeys['b:'.$r['barcode']]) && $newKeys['b:'.$r['barcode']] !== $key) {
                        $errors[] = 'الباركود مكرر لصنفين مختلفين في الملف';
                    }
                    if ($r['barcode'] !== '') {
                        $newKeys['b:'.$r['barcode']] = $key;
                    }
                    $r['new_key'] = $key;
                }
            }
            $r += ['item_id' => $id, 'status' => $status, 'qty_n' => (int) $qty, 'cost_n' => $cost ?? 0, 'errors' => $errors,
                'item_name' => $id ? $items[$id]->name : $r['name'], 'item_code' => $id ? $items[$id]->code : ($r['code'] ?: 'جديد')];
            $rows[] = $r;
        }
        if (! $rows) {
            throw new AccountingException('لا توجد أسطر بكميات في الملف.');
        }
        $valid = array_filter($rows, fn ($r) => ! $r['errors']);

        return [
            'rows' => $rows,
            'errors' => count($rows) - count($valid),
            'new' => count(array_unique(array_map(fn ($r) => $r['new_key'], array_filter($valid, fn ($r) => $r['status'] === 'new')))),
            'qty' => array_sum(array_column($valid, 'qty_n')),
            'value' => array_sum(array_map(fn ($r) => Money::toMinor(Money::multiply((string) $r['cost_n'], $r['qty_n'])), $valid)),
        ];
    }

    /** إنشاء الأصناف الناقصة وترحيل مستند الرصيد الافتتاحي */
    public function import(array $parsed, array $data, User $user, bool $updatePrices): StockDocument
    {
        if ($parsed['errors']) {
            throw new AccountingException('صحح الأسطر التي بها أخطاء ثم ارفع الملف من جديد.');
        }

        return DB::transaction(function () use ($parsed, $data, $updatePrices) {
            $created = [];
            $lines = [];
            foreach ($parsed['rows'] as $r) {
                $item = $r['item_id'] ? Item::find($r['item_id']) : ($created[$r['new_key']] ??= $this->createItem($r));
                if ($r['item_id']) {
                    $this->attachBarcode($item, $r['barcode']);
                }
                if ($r['warranty'] !== '') {
                    $months = (int) $this->number($r['warranty']);
                    $item->update(['warranty_period' => $months ?: null, 'warranty_unit' => 'month']);
                }
                if ($r['item_id'] && $updatePrices && $r['sale_price'] !== '') {
                    $item->update(array_filter(['sale_price' => $this->number($r['sale_price']), 'wholesale_price' => $r['wholesale_price'] !== '' ? $this->number($r['wholesale_price']) : null], fn ($v) => $v !== null));
                }
                // دمج الصنف المكرر بمتوسط التكلفة
                $l = $lines[$item->id] ?? ['qty' => 0, 'value' => 0, 'imei' => []];
                $l['qty'] += $r['qty_n'];
                $l['value'] += Money::toMinor(Money::multiply((string) $r['cost_n'], $r['qty_n']));
                if ($r['imei'] !== '') {
                    $l['imei'][] = $r['imei'];
                }
                $lines[$item->id] = $l;
            }
            $doc = $this->documents->postOpening([
                'doc_date' => $data['doc_date'], 'warehouse_id' => $data['warehouse_id'], 'notes' => $data['notes'] ?? 'رصيد افتتاحي مستورد من ملف إكسل',
                'lines' => collect($lines)->map(fn ($l, $id) => ['item_id' => $id, 'qty' => $l['qty'], 'unit_cost' => Money::fromMinor((int) round($l['value'] / $l['qty'])), 'total_cost' => Money::fromMinor($l['value']),
                    'imei' => $l['imei'] ? mb_substr(implode(', ', $l['imei']), 0, 1000) : null])->values()->all(),
            ]);
            AuditLog::record('stock.import', "استيراد رصيد افتتاحي من إكسل {$doc->number}: ".count($lines).' صنف، منها '.count($created).' جديد', $doc);

            return $doc;
        });
    }

    /** باركود الملف لصنف موجود: الرئيسي إن كان فارغاً، وإلا باركود إضافي */
    private function attachBarcode(Item $item, string $code): void
    {
        if ($code === '' || mb_strlen($code) > 64 || in_array($code, $item->allBarcodes(), true)) {
            return;
        }
        if (Item::where('barcode', $code)->exists() || ItemBarcode::where('barcode', $code)->exists()) {
            return;
        }
        $item->barcode ? $item->barcodes()->create(['barcode' => $code]) : $item->update(['barcode' => $code]);
        $item->unsetRelation('barcodes');
    }

    /** الباركود كنص: الأرقام الطويلة في الإكسل قد تُقرأ كعدد عشري (8.8E+12) */
    private function barcode(array $map, array $cells): string
    {
        if (! isset($map['barcode'])) {
            return '';
        }
        $v = $cells[$map['barcode']] ?? '';
        if (is_float($v) || is_int($v)) {
            return $v == floor($v) ? number_format($v, 0, '.', '') : rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
        }

        return trim((string) $v);
    }

    private function createItem(array $r): Item
    {
        $cat = ItemCategory::firstOrCreate(['name' => $r['category'] !== '' ? $r['category'] : 'غير مصنف'], ['is_active' => true, 'sort' => (int) ItemCategory::max('sort') + 1]);
        $code = $r['code'] !== '' && ! Item::where('code', $r['code'])->exists() ? $r['code'] : Item::nextCode();
        $barcode = $r['barcode'] !== '' && ! Item::where('barcode', $r['barcode'])->exists() && ! ItemBarcode::where('barcode', $r['barcode'])->exists() ? $r['barcode'] : null;

        return Item::create([
            'code' => $code, 'name' => mb_substr($r['name'], 0, 150), 'category_id' => $cat->id, 'barcode' => $barcode, 'unit' => $r['unit'] !== '' ? mb_substr($r['unit'], 0, 20) : 'قطعة',
            'sale_price' => $this->number($r['sale_price']) ?? 0, 'wholesale_price' => $r['wholesale_price'] !== '' ? $this->number($r['wholesale_price']) : null,
            'track_imei' => $r['imei'] !== '', 'is_active' => true,
        ]);
    }

    /** رقم من خلية إكسل: يقبل الأرقام العربية والفواصل */
    public function number(string $v): ?float
    {
        $v = str_replace(['٫', '،', ',', ' ', "\u{00A0}"], ['.', '', '', '', ''], strtr(trim($v), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));

        return $v !== '' && is_numeric($v) ? (float) $v : null;
    }

    public function clean(string $s): string
    {
        return preg_replace('/\s+/u', ' ', trim(str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $s)));
    }
}
