@php
    $printer = \App\Models\Printer::for('receipt', $job->branch_id);
    $pw = $printer?->paperWidth() ?? 80;
    $company = \App\Models\Setting::get('company_name', 'محل الهواتف');
    $phone = \App\Models\Setting::get('company_phone');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>إيصال استلام {{ $job->number }}</title>
<style>
    @page { size: {{ $pw }}mm auto; margin: 0; }
    body { font-family: Tahoma, Arial, sans-serif; width: {{ $pw - 8 }}mm; margin: 0 auto; padding: 3mm 0; font-size: 12px; color: #000; }
    h1 { font-size: 16px; text-align: center; margin: 0 0 2px; }
    .c { text-align: center; } .num { direction: ltr; unicode-bidi: embed; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; }
    .r { text-align: left; } .b { font-weight: bold; } .big { font-size: 18px; }
    .no-print { text-align: center; margin: 10px 0; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body onload="setTimeout(() => print(), 300)">
<h1>{{ $company }}</h1>
<div class="c">{{ $job->branch?->name }} @if ($phone)· <span class="num">{{ $phone }}</span>@endif</div>
<hr>
<div class="c b">إيصال استلام جهاز للصيانة</div>
<div class="c big b num">{{ $job->number }}</div>
<hr>
<table>
    <tr><td>التاريخ</td><td class="r num">{{ $job->created_at->format('Y-m-d H:i') }}</td></tr>
    <tr><td>الزبون</td><td class="r">{{ $job->partyName() }}</td></tr>
    <tr><td>الهاتف</td><td class="r num">{{ $job->partyPhone() }}</td></tr>
    <tr><td>الجهاز</td><td class="r">{{ $job->device }}</td></tr>
    @if ($job->imei)<tr><td>IMEI</td><td class="r num">{{ $job->imei }}</td></tr>@endif
    @if ($job->accessories)<tr><td>المرفقات</td><td class="r">{{ $job->accessories }}</td></tr>@endif
    @if ($job->condition)<tr><td>حالة الجهاز</td><td class="r">{{ $job->condition }}</td></tr>@endif
    @if ($job->estimate !== null)<tr><td>التكلفة التقديرية</td><td class="r num">{{ money($job->estimate) }}</td></tr>@endif
    @if ($job->promised_date)<tr><td>الموعد المتوقع</td><td class="r num">{{ $job->promised_date->format('Y-m-d') }}</td></tr>@endif
</table>
<hr>
<div><b>العطل:</b> {{ $job->problem }}</div>
<hr>
<div style="font-size:10px">احتفظ بهذا الإيصال لاستلام جهازك. المحل غير مسؤول عن الأجهزة التي لا تُستلم خلال 60 يوماً من جاهزيتها.</div>
<div class="no-print"><button onclick="print()">طباعة</button> <button onclick="close()">إغلاق</button></div>
</body>
</html>
