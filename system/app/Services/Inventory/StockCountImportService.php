<?php

namespace App\Services\Inventory;

use App\Exceptions\AccountingException;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\StockBalance;
use App\Models\Warehouse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * تسوية الجرد من ملف إكسل: قالب بأصناف المستودع وكمياتها في النظام، يكتب الموظف «الكمية الفعلية»
 * ثم يُرفع الملف فتُحمّل الأصناف في شاشة التسوية للمراجعة (العجز والفائض) قبل الترحيل.
 */
class StockCountImportService
{
    public const COLUMNS = [
        'code' => 'كود الصنف',
        'name' => 'اسم الصنف',
        'barcode' => 'الباركود',
        'category' => 'القسم',
        'system_qty' => 'الكمية في النظام',
        'counted' => 'الكمية الفعلية',
    ];

    public function __construct(private StockImportService $helper) {}

    public function template(string $path, Warehouse $wh, ?int $categoryId, bool $onlyInStock): void
    {
        $balances = StockBalance::where('warehouse_id', $wh->id)->pluck('qty', 'item_id');
        $items = Item::with('category')->where('is_active', true)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($onlyInStock, fn ($q) => $q->whereIn('id', $balances->filter(fn ($q) => $q != 0)->keys()))
            ->orderBy('category_id')->orderBy('name')->get();

        $w = new Writer;
        $w->openToFile($path);
        $sheet = $w->getCurrentSheet();
        $sheet->setName('الجرد');
        $sheet->setSheetView(new SheetView(rightToLeft: true, freezeRow: 2));
        $sheet->setColumnWidth(12, 1);
        $sheet->setColumnWidth(38, 2);
        $sheet->setColumnWidth(18, 3, 4);
        $sheet->setColumnWidth(16, 5, 6);
        $head = (new Style)->withFontBold(true)->withBackgroundColor('DDE7FB');
        $w->addRow(Row::fromValuesWithStyle(array_values(self::COLUMNS), $head));
        foreach ($items as $i) {
            $w->addRow(Row::fromValues([$i->code, $i->name, $i->barcode, $i->category->name, (int) ($balances[$i->id] ?? 0), null]));
        }
        $help = $w->addNewSheetAndMakeItCurrent();
        $help->setName('تعليمات');
        $help->setSheetView(new SheetView(rightToLeft: true));
        $help->setColumnWidth(110, 1);
        foreach ([
            'الملف خاص بـ: '.$wh->name.' — تاريخ التنزيل '.now()->format('Y-m-d H:i'),
            'اكتب في عمود «الكمية الفعلية» العدد الذي وجدته فعلاً على الرف. صفر يعني لا يوجد شيء (عجز كامل).',
            'اترك «الكمية الفعلية» فارغة للصنف الذي لم تعدّه؛ لن يدخل في التسوية.',
            'عمود «الكمية في النظام» للمعلومة فقط — المنظومة تحسب الفرق بالرصيد لحظة الرفع.',
            'يمكن إضافة أصناف بالكود أو الباركود أو الاسم. إذا تكرر الصنف في أكثر من سطر تُجمع كمياته (مثلاً رف ومخزن خلفي).',
            'بعد الرفع تظهر الأصناف في شاشة التسوية بالعجز والفائض، راجعها ثم اضغط «ترحيل المستند».',
        ] as $line) {
            $w->addRow(Row::fromValues([$line]));
        }
        $w->close();
    }

    /** @return array{lines: list<array{item_id:int, counted_qty:int}>, errors: list<string>, skipped: int} */
    public function parse(string $path, string $extension): array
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
        if (count($raw) < 2) {
            throw new AccountingException('الملف فارغ.');
        }
        $header = array_map(fn ($h) => $this->helper->clean((string) $h), array_shift($raw));
        $map = [];
        foreach (self::COLUMNS as $key => $title) {
            if (($idx = array_search($this->helper->clean($title), $header, true)) !== false) {
                $map[$key] = $idx;
            }
        }
        if (! isset($map['counted'])) {
            throw new AccountingException('عمود «الكمية الفعلية» غير موجود. نزّل القالب من نفس الشاشة.');
        }
        if (! isset($map['code']) && ! isset($map['barcode']) && ! isset($map['name'])) {
            throw new AccountingException('يجب وجود عمود كود الصنف أو الباركود أو الاسم.');
        }

        $byCode = Item::pluck('id', 'code');
        $byBarcode = Item::whereNotNull('barcode')->pluck('id', 'barcode')->union(ItemBarcode::pluck('item_id', 'barcode'));
        $byName = Item::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [$this->helper->clean($n) => $id]);
        $counted = [];
        $errors = [];
        $skipped = 0;
        foreach ($raw as $n => $cells) {
            $get = fn ($k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $line = $n + 2;
            $c = $get('counted');
            if ($c === '') {
                if ($get('code').$get('barcode').$get('name') !== '') {
                    $skipped++;
                }

                continue;
            }
            $qty = $this->helper->number($c);
            $label = $get('name') ?: ($get('code') ?: $get('barcode'));
            if ($qty === null || $qty < 0 || floor($qty) != $qty) {
                $errors[] = "سطر {$line} ({$label}): الكمية الفعلية يجب أن تكون عدداً صحيحاً صفراً أو أكثر.";

                continue;
            }
            $id = ($get('code') !== '' ? ($byCode[$get('code')] ?? null) : null)
                ?? ($get('barcode') !== '' ? ($byBarcode[$get('barcode')] ?? null) : null)
                ?? ($get('name') !== '' ? ($byName[$this->helper->clean($get('name'))] ?? null) : null);
            if (! $id) {
                $errors[] = "سطر {$line} ({$label}): الصنف غير موجود في المنظومة.";

                continue;
            }
            $counted[$id] = ($counted[$id] ?? 0) + (int) $qty;
        }
        if (! $counted && ! $errors) {
            throw new AccountingException('لم تُكتب أي كمية فعلية في الملف.');
        }

        return [
            'lines' => collect($counted)->map(fn ($q, $id) => ['item_id' => (int) $id, 'counted_qty' => $q])->values()->all(),
            'errors' => $errors,
            'skipped' => $skipped,
        ];
    }
}
