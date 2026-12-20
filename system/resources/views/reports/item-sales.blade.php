@extends('layouts.app')
@section('title', 'تقرير مبيعات الأصناف')
@section('content')
@php
    $f2 = fn ($m) => amount(\App\Support\Money::fromMinor($m));
    $showCost = auth()->user()->can('inventory.costs');
@endphp
<x-page-header title="تقرير مبيعات الأصناف"><button onclick="print()" class="btn btn-outline-secondary no-print"><i class="bi bi-printer"></i></button></x-page-header>
@include('reports._sales-filters', ['withSearch' => true, 'sortOptions' => ['net_qty' => 'الأكثر مبيعاً (كمية)', 'net_value' => 'الأعلى قيمة', 'name' => 'الاسم']])

<div class="row g-2 mb-3">
    <div class="col-4 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">أصناف بيعت</div><div class="value num">{{ $rows->count() }}</div></div></div>
    <div class="col-4 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">الكمية المباعة</div><div class="value num">{{ $totals['sold_qty'] }}</div></div></div>
    <div class="col-4 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">المرتجع</div><div class="value num text-danger">{{ $totals['ret_qty'] }}</div></div></div>
    <div class="col-6 col-md-3"><div class="card p-2 h-100 stat-card"><div class="small text-muted">صافي قيمة المبيعات</div><div class="value num">{{ $f2($totals['net_value']) }}</div></div></div>
    @if ($showCost)<div class="col-6 col-md-3"><div class="card p-2 h-100 stat-card"><div class="small text-muted">الربح</div><div class="value num text-success">{{ $f2($totals['profit']) }}</div></div></div>@endif
</div>

<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>#</th><th>الصنف</th><th>القسم</th><th class="num">المباع</th><th class="num">المرتجع</th><th class="num">الصافي</th><th class="num">متوسط يومي</th><th class="num">صافي القيمة</th><th class="num">متوسط السعر</th>@if ($showCost)<th class="num">الربح</th>@endif<th class="num">الرصيد الحالي</th></tr></thead>
    <tbody>
    @forelse ($rows as $n => $r)
        @php $bal = $stock[$r['item']->id] ?? 0; @endphp
        <tr>
            <td class="text-muted small">{{ $n + 1 }}</td>
            <td><span data-item-quick="{{ $r['item']->id }}" role="button">{{ $r['item']->name }}</span><div class="small text-muted num">{{ $r['item']->code }}</div></td>
            <td class="small">{{ $r['item']->category->name }}</td>
            <td class="num">{{ $r['sold_qty'] }}</td>
            <td class="num text-danger">{{ $r['ret_qty'] ?: '' }}</td>
            <td class="num fw-semibold">{{ $r['net_qty'] }}</td>
            <td class="num small">{{ number_format($r['net_qty'] / $days, 2) }}</td>
            <td class="num">{{ $f2($r['net_value']) }}</td>
            <td class="num small">{{ $r['net_qty'] > 0 ? $f2((int) round($r['net_value'] / $r['net_qty'])) : '—' }}</td>
            @if ($showCost)<td class="num {{ $r['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $f2($r['profit']) }}</td>@endif
            <td class="num {{ $bal <= 0 ? 'text-danger fw-semibold' : '' }}">{{ $bal }}</td>
        </tr>
    @empty
        <tr><td colspan="11" class="text-center text-muted py-4">لا توجد مبيعات في هذه الفترة</td></tr>
    @endforelse
    </tbody>
    @if ($rows->isNotEmpty())
        <tfoot><tr class="row-total"><td colspan="3">الإجمالي</td><td class="num">{{ $totals['sold_qty'] }}</td><td class="num">{{ $totals['ret_qty'] }}</td><td class="num">{{ $totals['net_qty'] }}</td><td></td><td class="num">{{ $f2($totals['net_value']) }}</td><td></td>@if ($showCost)<td class="num">{{ $f2($totals['profit']) }}</td>@endif<td></td></tr></tfoot>
    @endif
</table>
</div></div>
@endsection
