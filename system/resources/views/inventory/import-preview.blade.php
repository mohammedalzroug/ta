@extends('layouts.app')
@section('title', 'مراجعة الاستيراد')
@section('content')
<x-page-header title="مراجعة الرصيد الافتتاحي قبل الترحيل">
    <a href="{{ route('stock-import.create') }}" class="btn btn-light"><i class="bi bi-arrow-right"></i> رفع ملف آخر</a>
</x-page-header>
<div class="row g-2 mb-3 text-center">
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">الأسطر</div><div class="fw-bold num">{{ count($p['rows']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">أصناف جديدة ستُنشأ</div><div class="fw-bold num">{{ $p['new'] }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">إجمالي الكمية</div><div class="fw-bold num">{{ number_format($p['qty']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2"><div class="small text-muted">قيمة المخزون</div><div class="fw-bold num">{{ money(\App\Support\Money::fromMinor($p['value'])) }}</div></div></div>
</div>
<div class="small text-muted mb-2">{{ $file }} → {{ $wh->name }} بتاريخ <span class="num">{{ $date }}</span>@if ($updatePrices) · مع تحديث أسعار البيع @endif</div>
@if ($p['errors'])
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> يوجد {{ $p['errors'] }} سطر به أخطاء (مظللة بالأحمر). صححها في الملف ثم ارفعه من جديد.</div>
@endif
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th class="num">سطر</th><th>الصنف</th><th>الحالة</th><th>القسم</th><th class="num">الكمية</th><th class="num">تكلفة الوحدة</th><th class="num">القيمة</th><th class="num">سعر البيع</th></tr></thead>
    <tbody>
    @foreach ($p['rows'] as $r)
        <tr class="{{ $r['errors'] ? 'table-danger' : '' }}">
            <td class="num">{{ $r['row'] }}</td>
            <td>{{ $r['item_name'] }} <span class="small text-muted num">{{ $r['item_code'] }}</span>@if ($r['barcode'])<div class="small text-muted num"><i class="bi bi-upc"></i> {{ $r['barcode'] }}</div>@endif @if ($r['warranty'] ?? '')<div class="small text-success"><i class="bi bi-shield-check"></i> ضمان {{ $r['warranty'] }} شهر</div>@endif
                @foreach ($r['errors'] as $e)<div class="small text-danger">{{ $e }}</div>@endforeach</td>
            <td>{!! $r['status'] === 'new' ? '<span class="badge text-bg-info">جديد</span>' : '<span class="badge text-bg-light">موجود</span>' !!}</td>
            <td class="small">{{ $r['category'] }}</td>
            <td class="num">{{ $r['qty'] }}</td><td class="num">{{ $r['unit_cost'] }}</td>
            <td class="num">{{ $r['errors'] ? '' : amount(\App\Support\Money::multiply((string) $r['cost_n'], $r['qty_n'])) }}</td>
            <td class="num">{{ $r['sale_price'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div></div>
@unless ($p['errors'])
    <form method="POST" action="{{ route('stock-import.store') }}" onsubmit="if (!confirm('ترحيل الرصيد الافتتاحي؟')) return false; this.querySelector('button').disabled = true;">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <button class="btn btn-brand btn-lg"><i class="bi bi-check2-circle"></i> ترحيل الرصيد الافتتاحي</button>
    </form>
@endunless
@endsection
