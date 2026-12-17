<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>ملصقات الباركود</title>
<style>
    @if ($sheet)
    @page { size: A4; margin: 8mm; }
    .sheet { display: flex; flex-wrap: wrap; gap: 2mm; }
    @else
    @page { size: {{ $w }}mm {{ $h }}mm; margin: 0; }
    .label { page-break-after: always; break-after: page; }
    @endif
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Tahoma, Arial, sans-serif; color: #000; }
    .label { width: {{ $w }}mm; height: {{ $h }}mm; padding: 1mm 1.5mm; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
    @if ($sheet) .label { outline: 1px dashed #ccc; } @endif
    .co { font-size: 6pt; line-height: 1.1; }
    .nm { font-size: 7pt; line-height: 1.15; max-height: 2.3em; overflow: hidden; font-weight: bold; }
    .bc { width: 100%; height: {{ max(6, round($h * 0.38)) }}mm; margin: .5mm 0; }
    .bc svg { width: 100%; height: 100%; display: block; }
    .cd { font-size: 7pt; direction: ltr; letter-spacing: .5px; line-height: 1; }
    .pr { font-size: 9pt; font-weight: bold; line-height: 1.2; }
    .no-print { text-align: center; padding: 10px; font-family: Tahoma; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body onload="setTimeout(() => print(), 300)">
<div class="no-print">{{ count($labels) }} ملصق · مقاس <span dir="ltr">{{ $w }}×{{ $h }}</span> مم <button onclick="print()">طباعة</button></div>
<div class="{{ $sheet ? 'sheet' : '' }}">
@foreach ($labels as $item)
    @php $code = $item->barcode ?: $item->code; @endphp
    <div class="label">
        @if ($company && $h >= 30)<div class="co">{{ $company }}</div>@endif
        @if ($showName)<div class="nm">{{ $item->name }}</div>@endif
        <div class="bc">{!! \App\Support\Barcode128::svg($code, 40) !!}</div>
        <div class="cd">{{ $code }}</div>
        @if ($showPrice)<div class="pr">{{ amount($item->sale_price) }} د.ل</div>@endif
    </div>
@endforeach
</div>
</body>
</html>
