@extends('layouts.app')
@section('title', 'تقرير الأرباح')
@section('content')
@php
    $f2 = fn ($m) => amount(\App\Support\Money::fromMinor($m));
    $pct = fn ($p, $v) => $v ? number_format($p * 100 / $v, 1).'%' : '—';
@endphp
<x-page-header title="تقرير الأرباح"><button onclick="print()" class="btn btn-outline-secondary no-print"><i class="bi bi-printer"></i></button></x-page-header>
@include('reports._sales-filters', ['byOptions' => ['item' => 'الأصناف المباعة', 'category' => 'الأقسام'], 'sortOptions' => ['profit' => 'الأعلى ربحاً', 'net_value' => 'الأعلى مبيعاً', 'net_qty' => 'الأكثر كمية', 'margin' => 'أعلى نسبة ربح'], 'withSearch' => $by === 'item'])

<div class="row g-2 mb-3">
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">صافي مبيعات الأصناف</div><div class="value num">{{ $f2($totals['net_value']) }}</div><div class="small text-muted">بعد مرتجعات <span class="num">{{ $f2($totals['ret_value']) }}</span></div></div></div>
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">تكلفة المباع</div><div class="value num">{{ $f2($totals['cost']) }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2 h-100 stat-card"><div class="small text-muted">ربح الأصناف</div><div class="value num {{ $totals['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $f2($totals['profit']) }}</div><div class="small text-muted num">{{ $pct($totals['profit'], $totals['net_value']) }}</div></div></div>
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">ربح الخدمات</div><div class="value num">{{ $f2($totals['services']) }}</div><div class="small text-muted">بعد نصيب الفنيين</div></div></div>
    <div class="col-12 col-md-3"><div class="card p-2 h-100 stat-card border-success"><div class="small text-muted">مجمل الربح (أصناف + خدمات)</div><div class="value num fw-bold {{ $totals['profit'] + $totals['services'] < 0 ? 'text-danger' : 'text-success' }}">{{ $f2($totals['profit'] + $totals['services']) }}</div><div class="small text-muted">قبل المصروفات التشغيلية</div></div></div>
</div>

<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr>
        <th>#</th><th>{{ $by === 'category' ? 'القسم' : 'الصنف' }}</th>@if ($by === 'category')<th class="num">أصناف</th>@endif
        <th class="num">الكمية الصافية</th><th class="num">المرتجع</th><th class="num">صافي المبيعات</th><th class="num">التكلفة</th><th class="num">الربح</th><th class="num">نسبة الربح</th><th class="num">من إجمالي الربح</th>
    </tr></thead>
    <tbody>
    @forelse ($list as $n => $r)
        <tr>
            <td class="text-muted small">{{ $n + 1 }}</td>
            @if ($by === 'category')
                <td><a href="{{ request()->fullUrlWithQuery(['by' => 'item', 'category_id' => $r['category_id']]) }}">{{ $r['name'] }}</a></td><td class="num">{{ $r['items'] }}</td>
            @else
                <td><span data-item-quick="{{ $r['item']->id }}" role="button">{{ $r['item']->name }}</span><div class="small text-muted">{{ $r['item']->category->name }} · <span class="num">{{ $r['item']->code }}</span></div></td>
            @endif
            <td class="num">{{ $r['net_qty'] }}</td>
            <td class="num text-danger">{{ $r['ret_qty'] ?: '' }}</td>
            <td class="num">{{ $f2($r['net_value']) }}</td>
            <td class="num">{{ $f2($r['cost']) }}</td>
            <td class="num fw-semibold {{ $r['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $f2($r['profit']) }}</td>
            <td class="num">{{ $pct($r['profit'], $r['net_value']) }}</td>
            <td class="num small text-muted">{{ $totals['profit'] > 0 ? $pct($r['profit'], $totals['profit']) : '' }}</td>
        </tr>
    @empty
        <tr><td colspan="10" class="text-center text-muted py-4">لا توجد مبيعات في هذه الفترة</td></tr>
    @endforelse
    </tbody>
    @if ($list->isNotEmpty())
        <tfoot><tr class="row-total"><td colspan="{{ $by === 'category' ? 3 : 2 }}">الإجمالي</td><td class="num">{{ $totals['net_qty'] }}</td><td></td><td class="num">{{ $f2($totals['net_value']) }}</td><td class="num">{{ $f2($totals['cost']) }}</td><td class="num">{{ $f2($totals['profit']) }}</td><td class="num">{{ $pct($totals['profit'], $totals['net_value']) }}</td><td></td></tr></tfoot>
    @endif
</table>
</div></div>

@if ($services)
<div class="card"><div class="card-header fw-semibold"><i class="bi bi-tools"></i> ربح الخدمات</div><div class="table-responsive">
<table class="table table-sm mb-0">
    <thead><tr><th>الخدمة</th><th class="num">العدد</th><th class="num">الإيراد</th><th class="num">نصيب الفنيين</th><th class="num">الربح</th></tr></thead>
    <tbody>@foreach ($services as $s)<tr><td>{{ $s['label'] }}</td><td class="num">{{ $s['count'] }}</td><td class="num">{{ $f2($s['revenue']) }}</td><td class="num">{{ $f2($s['share']) }}</td><td class="num text-success">{{ $f2($s['profit']) }}</td></tr>@endforeach</tbody>
</table></div></div>
@endif
@endsection
