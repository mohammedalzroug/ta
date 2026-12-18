<?php

namespace App\Services\Export;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * يحوّل صفحة تقرير أو فاتورة (كما تظهر على الشاشة) إلى ملف Excel أو PDF.
 * يأخذ محتوى <main> فقط ويحذف أزرار وقوائم ونماذج الشاشة (no-print) ثم:
 *  - Excel: يكتب الجداول كما هي (مع دمج الخلايا) والأرقام كأرقام قابلة للجمع.
 *  - PDF: يعيد بناء الصفحة بتنسيق طباعة بسيط باتجاه عربي.
 */
class PageExporter
{
    private DOMXPath $xp;

    private string $title = '';

    /** @var array<int, array{type: string, text?: string, grid?: array, html?: string, cols?: int}> */
    private array $blocks = [];

    public static function routeAllowed(?string $name): bool
    {
        if (! $name) {
            return false;
        }
        foreach (config('export.routes', []) as $pattern) {
            if (\Illuminate\Support\Str::is($pattern, $name)) {
                return true;
            }
        }

        return false;
    }

    public function load(string $html): self
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $this->xp = new DOMXPath($dom);

        $main = $this->xp->query('//main')->item(0) ?? $dom->documentElement;
        $h1 = $this->xp->query('.//h1', $main)->item(0);
        $this->title = $h1 ? $this->clean($h1->textContent) : $this->clean($this->xp->query('//title')->item(0)?->textContent ?? 'تقرير');
        $h1?->parentNode?->removeChild($h1);

        $drop = [
            './/script', './/style', './/form', './/button', './/nav', './/select', './/input', './/textarea',
            './/*[contains(concat(" ", normalize-space(@class), " "), " no-print ")]',
            './/*[contains(concat(" ", normalize-space(@class), " "), " pagination ")]',
            './/*[contains(concat(" ", normalize-space(@class), " "), " btn ")]',
            './/*[contains(concat(" ", normalize-space(@class), " "), " dropdown-menu ")]',
            './/*[contains(concat(" ", normalize-space(@class), " "), " modal ")]',
            './/*[contains(concat(" ", normalize-space(@class), " "), " d-print-none ")]',
            './/*[@data-export="skip"]',
            './/i[contains(@class, "bi")]',
        ];
        foreach ($drop as $q) {
            foreach (iterator_to_array($this->xp->query($q, $main)) as $n) {
                $n->parentNode?->removeChild($n);
            }
        }

        $this->blocks = [];
        $this->walk($main);

        return $this;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function blocks(): array
    {
        return $this->blocks;
    }

    private function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'table') {
                $grid = $this->grid($child);
                if ($grid['rows']) {
                    $this->blocks[] = ['type' => 'table', 'grid' => $grid['rows'], 'cols' => $grid['cols']];
                }

                continue;
            }
            $isText = in_array($tag, ['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'li', 'dt', 'dd'], true)
                || ($tag === 'div' && $this->xp->query('.//div|.//table|.//ul|.//p', $child)->length === 0);
            if ($isText) {
                $text = $this->clean($this->text($child));
                if ($text !== '') {
                    $this->blocks[] = ['type' => 'text', 'text' => $text, 'strong' => in_array($tag, ['h2', 'h3', 'h4', 'h5', 'h6'], true)];
                }

                continue;
            }
            $this->walk($child);
        }
    }

    /** يحوّل جدول HTML إلى شبكة خلايا مع احترام colspan و rowspan. */
    private function grid(DOMElement $table): array
    {
        $rows = [];
        $taken = [];
        $r = 0;
        $maxCols = 0;
        foreach ($this->xp->query('./thead/tr|./tbody/tr|./tfoot/tr|./tr', $table) as $tr) {
            $c = 0;
            $cells = [];
            foreach ($this->xp->query('./th|./td', $tr) as $cell) {
                while (isset($taken[$r][$c])) {
                    $cells[$c] = $taken[$r][$c];
                    $c++;
                }
                $span = max(1, (int) $cell->getAttribute('colspan'));
                $rspan = max(1, (int) $cell->getAttribute('rowspan'));
                $info = [
                    'text' => $this->clean($this->text($cell)),
                    'rows' => $rspan,
                    'num' => str_contains(' '.$cell->getAttribute('class').' ', ' num '),
                    'head' => strtolower($cell->tagName) === 'th',
                    'span' => $span,
                    'bold' => str_contains(' '.$tr->getAttribute('class').' ', ' row-total ') || str_contains($tr->getAttribute('class'), 'row-group') || str_contains($cell->getAttribute('class'), 'fw-bold'),
                ];
                $cells[$c] = $info;
                for ($k = 1; $k < $span; $k++) {
                    $cells[$c + $k] = ['text' => '', 'head' => $info['head'], 'span' => 0, 'bold' => $info['bold'], 'skip' => true];
                }
                for ($rr = 1; $rr < $rspan; $rr++) {
                    for ($k = 0; $k < $span; $k++) {
                        $taken[$r + $rr][$c + $k] = ['text' => '', 'head' => $info['head'], 'span' => 0, 'bold' => $info['bold'], 'skip' => true];
                    }
                }
                $c += $span;
            }
            while (isset($taken[$r][$c])) {
                $cells[$c] = $taken[$r][$c];
                $c++;
            }
            ksort($cells);
            $nonEmpty = array_filter($cells, fn ($x) => $x['text'] !== '');
            if ($nonEmpty) {
                $rows[] = $cells;
                $maxCols = max($maxCols, $c);
            }
            $r++;
        }

        return ['rows' => $rows, 'cols' => $maxCols];
    }

    /** نص العنصر مع فاصل بين العناصر المتجاورة (حتى لا تلتصق «الإجمالي40.000»). */
    private function text(DOMNode $n): string
    {
        if ($n->nodeType === XML_TEXT_NODE) {
            return $n->nodeValue;
        }
        $out = '';
        foreach ($n->childNodes as $c) {
            $out .= $c instanceof DOMElement ? ' '.$this->text($c).' ' : $this->text($c);
        }

        return $out;
    }

    private function clean(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $s)));
    }

    /** المبلغ المنسّق (1,234.500 أو -12.50 أو (1,234.500)) يصبح رقماً في Excel. */
    public static function number(string $text): ?float
    {
        $t = str_replace(['$', 'د.ل', '%'], '', $text);
        $t = trim($t);
        if (preg_match('/^\((-?[\d,]+\.\d+)\)$/', $t, $m)) {
            return -1 * (float) str_replace(',', '', $m[1]);
        }
        if (preg_match('/^-?[\d,]+\.\d+$/', $t)) {
            return (float) str_replace(',', '', $t);
        }

        return null;
    }

    private function fileName(string $ext): string
    {
        $base = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $this->title) ?: 'report';

        return $base.' '.now()->format('Y-m-d').'.'.$ext;
    }

    private function meta(): array
    {
        $lines = [company_name()];
        $q = request()->query();
        if (! empty($q['from']) || ! empty($q['to'])) {
            $lines[] = 'الفترة: من '.($q['from'] ?? '…').' إلى '.($q['to'] ?? '…');
        }
        $lines[] = 'تاريخ الاستخراج: '.now()->format('Y-m-d H:i').' — '.(auth()->user()?->name ?? '');

        return $lines;
    }

    public function xlsx(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'rsn').'.xlsx';
        $options = new Options;
        $cols = max([1, ...array_map(fn ($b) => $b['cols'] ?? 1, $this->blocks)]);
        $options->setColumnWidthForRange(16, 1, max(1, $cols));
        $writer = new Writer($options);
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $sheet->setName(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $this->title), 0, 31) ?: 'Sheet1');
        $sheet->setSheetView(new \OpenSpout\Writer\XLSX\Entity\SheetView(rightToLeft: true));

        $titleStyle = (new Style)->withFontBold(true)->withFontSize(14);
        $headStyle = (new Style)->withFontBold(true)->withBackgroundColor('DDE3F7');
        $boldStyle = (new Style)->withFontBold(true);
        $numFmt = (new Style)->withFormat('#,##0.000;-#,##0.000;""');
        $numBold = (new Style)->withFormat('#,##0.000;-#,##0.000;""')->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle([$this->title], $titleStyle));
        foreach ($this->meta() as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }
        $writer->addRow(Row::fromValues(['']));

        $rowIndex = count($this->meta()) + 2; // صفوف مكتوبة (0-based بعد العنوان)
        $merges = [];
        foreach ($this->blocks as $b) {
            if ($b['type'] === 'text') {
                $writer->addRow(Row::fromValuesWithStyle([$b['text']], ! empty($b['strong']) ? $boldStyle : new Style));
                $rowIndex++;

                continue;
            }
            foreach ($b['grid'] as $cells) {
                $out = [];
                for ($c = 0; $c < $b['cols']; $c++) {
                    $cell = $cells[$c] ?? ['text' => '', 'head' => false, 'span' => 1, 'bold' => false];
                    $n = $cell['head'] ? null : self::number($cell['text']);
                    if ($n === null && ! $cell['head'] && ! empty($cell['num']) && preg_match('/^(-?[1-9]\d{0,6}|0)$/', $cell['text'])) {
                        $n = (int) $cell['text'];
                    }
                    if (is_int($n)) {
                        $out[] = $cell['bold'] ? Cell::fromValue($n, $boldStyle) : Cell::fromValue($n);
                    } elseif ($n !== null) {
                        $out[] = Cell::fromValue($n, $cell['bold'] ? $numBold : $numFmt);
                    } else {
                        $style = $cell['head'] ? $headStyle : ($cell['bold'] ? $boldStyle : null);
                        $out[] = $style ? Cell::fromValue($cell['text'], $style) : Cell::fromValue($cell['text']);
                    }
                    if (($cell['span'] ?? 1) > 1 || ($cell['rows'] ?? 1) > 1) {
                        $merges[] = [$c, $rowIndex + 1, $c + max(1, $cell['span']) - 1, $rowIndex + ($cell['rows'] ?? 1)];
                    }
                }
                $writer->addRow(new Row($out));
                $rowIndex++;
            }
            $writer->addRow(Row::fromValues(['']));
            $rowIndex++;
        }
        foreach ($merges as [$c1, $r1, $c2, $r2]) {
            $options->mergeCells($c1, $r1, $c2, $r2, $sheet->getIndex());
        }
        $writer->close();

        return response()->download($path, $this->fileName('xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ], ResponseHeaderBag::DISPOSITION_ATTACHMENT)->deleteFileAfterSend();
    }

    public function pdfHtml(): string
    {
        $e = fn ($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        // التواريخ والأرقام والرموز اللاتينية داخل نص عربي تُعرض من اليسار لليمين
        $ltr = function ($s) use ($e) {
            $parts = preg_split('/([A-Za-z0-9$][A-Za-z0-9\-\/:.,%$#]*(?: +[A-Za-z0-9$][A-Za-z0-9\-\/:.,%$#]*)*)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
            $out = '';
            foreach ($parts as $i => $p) {
                $out .= $i % 2 ? '<bdo dir="ltr">'.$e($p).'</bdo>' : $e($p);
            }

            return $out;
        };
        $meta = $this->meta();
        $html = '<div class="hdr"><div class="co">'.$e(array_shift($meta)).'</div><h1>'.$e($this->title).'</h1>';
        foreach ($meta as $m) {
            $html .= '<div class="meta">'.$ltr($m).'</div>';
        }
        $html .= '</div>';
        $texts = [];
        $flush = function () use (&$texts, &$html, $ltr) {
            if ($texts) {
                $html .= '<table class="info"><tr>';
                foreach ($texts as $i => $t) {
                    if ($i && $i % 3 === 0) {
                        $html .= '</tr><tr>';
                    }
                    $html .= '<td'.($t['strong'] ? ' class="b"' : '').'>'.$ltr($t['text']).'</td>';
                }
                $html .= '</tr></table>';
                $texts = [];
            }
        };
        foreach ($this->blocks as $b) {
            if ($b['type'] === 'text') {
                $texts[] = $b;

                continue;
            }
            $flush();
            $html .= '<table class="grid">';
            $headDone = false;
            foreach ($b['grid'] as $cells) {
                $isHead = collect($cells)->every(fn ($c) => $c['head']);
                $html .= '<tr'.($isHead ? ' class="th"' : '').'>';
                for ($c = 0; $c < $b['cols']; $c++) {
                    $cell = $cells[$c] ?? ['text' => '', 'head' => false, 'span' => 1, 'bold' => false];
                    if (! empty($cell['skip'])) {
                        continue;
                    }
                    $cls = [];
                    if (self::number($cell['text']) !== null) {
                        $cls[] = 'n';
                    }
                    if ($cell['bold'] || $cell['head']) {
                        $cls[] = 'b';
                    }
                    $span = ($cell['span'] > 1 ? ' colspan="'.$cell['span'].'"' : '').(($cell['rows'] ?? 1) > 1 ? ' rowspan="'.$cell['rows'].'"' : '');
                    $html .= '<td'.$span.($cls ? ' class="'.implode(' ', $cls).'"' : '').'>'.$ltr($cell['text']).'</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        $flush();

        return $html;
    }

    public function pdf(): \Illuminate\Http\Response
    {
        $wide = max([0, ...array_map(fn ($b) => $b['cols'] ?? 0, $this->blocks)]) > 7;
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $wide ? 'A4-L' : 'A4',
            'default_font' => 'dejavusans',
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tmp,
            'margin_top' => 12, 'margin_bottom' => 14, 'margin_left' => 10, 'margin_right' => 10,
        ]);
        $mpdf->SetTitle($this->title);
        $mpdf->SetFooter(config('app.product').'|{PAGENO} / {nbpg}|'.now()->format('Y-m-d'));
        $css = <<<'CSS'
            body { font-family: dejavusans; font-size: 9pt; color: #222; }
            .hdr { border-bottom: 2px solid #4361ee; margin-bottom: 8px; padding-bottom: 4px; }
            .co { font-size: 10pt; color: #4361ee; font-weight: bold; }
            h1 { font-size: 15pt; margin: 2px 0 4px; }
            .meta { font-size: 8pt; color: #666; }
            table.info { width: 100%; margin: 4px 0 8px; border-collapse: collapse; }
            table.info td { padding: 2px 4px; font-size: 9pt; vertical-align: top; }
            table.grid { width: 100%; border-collapse: collapse; margin: 4px 0 10px; }
            table.grid td { border: 0.6px solid #9aa3b5; padding: 3px 4px; }
            table.grid tr.th td { background: #e6eaf8; font-weight: bold; text-align: center; }
            td.n { text-align: left; direction: ltr; white-space: nowrap; }
            .b { font-weight: bold; }
            CSS;
        $mpdf->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($this->pdfHtml(), \Mpdf\HTMLParserMode::HTML_BODY);
        $name = $this->fileName('pdf');

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => (new ResponseHeaderBag)->makeDisposition(
                request()->boolean('inline') ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $name, 'report.pdf'),
        ]);
    }
}
