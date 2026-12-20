<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>إيصال {{ $inv->number }}</title>
<style>
    @php $pw = $printer?->paperWidth() ?? 80; @endphp
    @page { size: {{ $pw }}mm auto; margin: 0; }
    body { font-family: Tahoma, Arial, sans-serif; width: {{ $pw - 8 }}mm; margin: 0 auto; padding: 3mm 0; font-size: 12px; color: #000; }
    h1 { font-size: 16px; text-align: center; margin: 0 0 2px; }
    .c { text-align: center; } .num { direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; }
    .r { text-align: left; } .b { font-weight: bold; } .big { font-size: 15px; }
    .no-print { text-align: center; margin: 10px 0; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body onload="setTimeout(() => print(), 300)">
<h1>{{ $company }}</h1>
<div class="c">{{ $inv->branch->name }} @if ($phone)· <span class="num">{{ $phone }}</span>@endif</div>
<hr>
<table>
    <tr><td>فاتورة</td><td class="r num b">{{ $inv->number }}</td></tr>
    <tr><td>التاريخ</td><td class="r num">{{ $inv->invoice_date->format('Y-m-d') }} {{ $inv->created_at->format('H:i') }}</td></tr>
    <tr><td>الزبون</td><td class="r">{{ $inv->partyName() }}</td></tr>
    <tr><td>البائع</td><td class="r">{{ $inv->seller?->name }}</td></tr>
</table>
<hr>
<table>
    @foreach ($inv->lines as $l)
        <tr><td colspan="2">{{ $l->item->name }}</td></tr>
        <tr><td class="num">{{ $l->qty }} × {{ amount($l->unit_price, $inv->isUsd() ? 2 : 3) }}</td><td class="r num">{{ amount($l->line_total, $inv->isUsd() ? 2 : 3) }}</td></tr>
        @if ($l->imei)<tr><td colspan="2" class="num" style="font-size:10px">IMEI: {{ $l->imei }}</td></tr>@endif
        @if ($l->warranty_until)<tr><td colspan="2" style="font-size:10px">ضمان {{ $l->item->warrantyLabel() ?? '' }} — حتى <span class="num">{{ $l->warranty_until->format('Y-m-d') }}</span></td></tr>@endif
    @endforeach
    @foreach ($inv->services as $sv)
        <tr><td>{{ $sv->description }} ({{ $sv->typeLabel() }})</td><td class="r num">{{ amount($sv->amount, 3) }}</td></tr>
    @endforeach
</table>
<hr>
<table>
    @if ((float) $inv->discount)
        <tr><td>الإجمالي</td><td class="r num">{{ money($inv->subtotal, $inv->currency_code) }}</td></tr>
        <tr><td>الخصم</td><td class="r num">{{ money($inv->discount, $inv->currency_code) }}</td></tr>
    @endif
    <tr class="big b"><td>الصافي</td><td class="r num">{{ money($inv->total, $inv->currency_code) }}</td></tr>
    @foreach ($inv->payments as $p)<tr><td>{{ $p->methodLabel() }}@if ($p->reference)<br><small>{{ $p->referenceText() }}</small>@endif @if ($p->fxText())<br><small class="num">{{ $p->fxText() }}</small>@endif</td><td class="r num">{{ money($p->amount, $inv->currency_code) }}</td></tr>@endforeach
</table>
<hr>
<div class="c">شكراً لزيارتكم</div>
<div class="no-print"><button onclick="print()">طباعة</button> <button onclick="close()">إغلاق</button></div>
</body>
</html>
