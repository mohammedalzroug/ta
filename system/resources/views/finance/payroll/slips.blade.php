<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>قسائم مرتبات {{ $p->month }}</title>
<style>
    @page { size: A5; margin: 10mm; }
    body { font-family: Tahoma, Arial, sans-serif; font-size: 13px; color: #000; margin: 0; background: #f3f4f6; }
    .slip { background: #fff; max-width: 148mm; margin: 10px auto; padding: 8mm; border: 1px solid #ddd; page-break-after: always; break-after: page; }
    .slip:last-child { page-break-after: auto; break-after: auto; }
    h1 { font-size: 17px; margin: 0; } h2 { font-size: 14px; margin: 2px 0 0; font-weight: normal; }
    .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #000; padding-bottom: 6px; margin-bottom: 8px; }
    .num { direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; }
    table { width: 100%; border-collapse: collapse; margin-top: 6px; }
    th, td { padding: 4px 6px; border-bottom: 1px solid #ddd; text-align: right; }
    th { background: #f1f1f1; } td.v { text-align: left; width: 35%; }
    .tot td { font-weight: bold; border-top: 1px solid #000; }
    .net { margin-top: 10px; padding: 8px; border: 2px solid #000; display: flex; justify-content: space-between; font-size: 16px; font-weight: bold; }
    .info { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 12px; }
    .sign { display: flex; justify-content: space-between; margin-top: 28px; }
    .sign div { width: 40%; border-top: 1px solid #000; text-align: center; padding-top: 3px; font-size: 12px; }
    .muted { color: #555; font-size: 12px; }
    .no-print { text-align: center; margin: 10px; }
    @media print { body { background: #fff; } .slip { border: 0; margin: 0; max-width: none; padding: 0; } .no-print { display: none; } }
</style>
</head>
<body>
<div class="no-print"><button onclick="print()" style="font-size:15px;padding:6px 18px">طباعة</button></div>
@php
    $m = fn ($v) => number_format((float) $v, 3);
    $company = setting('company_name', 'محل الهواتف');
@endphp
@foreach ($lines as $l)
    @php
        $e = $l->employee;
        $earn = array_filter([
            'المرتب الأساسي' => $l->base_salary,
            'خصم غياب '.(float) $l->absence_days.' يوم' => (float) $l->absence_deduction ? -1 * (float) $l->absence_deduction : 0,
            'إضافي '.(float) $l->overtime_hours.' ساعة' => $l->overtime_amount,
            'مكافأة' => $l->bonus,
            'عمولات البيع' => $l->commissions,
            'نصيب الفني من الخدمات' => $l->technician_shares,
        ], fn ($v) => (float) $v != 0);
        $ded = array_filter([
            'قسط / استقطاع سلفة' => $l->advance_deduction,
            'عجز خزينة' => $l->shortage_deduction,
            'دين مشتريات من المحل' => $l->customer_deduction,
            'جزاء' => $l->penalty,
        ], fn ($v) => (float) $v != 0);
    @endphp
    <div class="slip">
        <div class="head">
            <div><h1>{{ $company }}</h1><h2>قسيمة مرتب شهر <span class="num">{{ $p->month }}</span></h2></div>
            <div class="muted">كشف <span class="num">{{ $p->number }}</span><br>{{ $p->statusLabel() }}</div>
        </div>
        <div class="info">
            <div>الموظف: <b>{{ $e->name }}</b></div>
            <div>الوظيفة: {{ $e->job_title ?: '—' }}</div>
            <div>الفرع: {{ $e->branch?->name ?? 'كل الفروع' }}</div>
            <div>الرقم: <span class="num">{{ $e->code }}</span></div>
        </div>
        <table>
            <tr><th>الاستحقاقات</th><th class="v">المبلغ</th></tr>
            @foreach ($earn as $k => $v)<tr><td>{{ $k }}</td><td class="v num">{{ $m($v) }}</td></tr>@endforeach
            <tr class="tot"><td>إجمالي الاستحقاق</td><td class="v num">{{ $m($l->gross) }}</td></tr>
        </table>
        @if ($ded)
            <table>
                <tr><th>الاستقطاعات</th><th class="v">المبلغ</th></tr>
                @foreach ($ded as $k => $v)<tr><td>{{ $k }}</td><td class="v num">{{ $m($v) }}</td></tr>@endforeach
                <tr class="tot"><td>إجمالي الاستقطاع</td><td class="v num">{{ $m($l->deductions()) }}</td></tr>
            </table>
        @endif
        <div class="net"><span>صافي المرتب</span><span class="num">{{ $m($l->net) }} د.ل</span></div>
        @if ($l->notes)<div class="muted" style="margin-top:6px">ملاحظة: {{ $l->notes }}</div>@endif
        <div class="sign"><div>توقيع المحاسب</div><div>توقيع الموظف بالاستلام</div></div>
    </div>
@endforeach
</body>
</html>
