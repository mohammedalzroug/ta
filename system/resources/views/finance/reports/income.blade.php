@extends('layouts.app')
@section('title', 'قائمة الدخل')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); @endphp
<x-page-header title="قائمة الدخل"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-3 no-print"><div class="row g-2 align-items-end">@include('reports._filters')<div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div></div></form>
<div class="card" style="max-width:760px"><div class="card-header bg-white text-center">
    <div class="fw-bold">{{ \App\Models\Setting::get('company_name') }}</div><div class="small text-muted">قائمة الدخل من <span class="num">{{ $from }}</span> إلى <span class="num">{{ $to }}</span>{{ $branchId ? ' — '.$branches->firstWhere('id', $branchId)?->name : '' }}</div></div>
<table class="table table-sm mb-0">
    @foreach ($r['revenues'] as $sec)@if ($sec['account']->system_key === 'sales_revenues')@include('finance.reports._section', ['sec' => $sec])@endif @endforeach
    <tr class="fw-semibold"><td>صافي المبيعات</td><td class="num text-end">{{ $m($r['net_sales']) }}</td></tr>
    @foreach ($r['expenses'] as $sec)@if ($sec['account']->system_key === 'cost_of_sales')@include('finance.reports._section', ['sec' => $sec])@endif @endforeach
    <tr class="row-total"><td>مجمل الربح @if ($r['margin'] !== null)<span class="small text-muted fw-normal">(هامش {{ $r['margin'] }}%)</span>@endif</td><td class="num text-end">{{ $m($r['gross']) }}</td></tr>
    @foreach ($r['other_revenues'] as $sec)@include('finance.reports._section', ['sec' => $sec])@endforeach
    @foreach ($r['operating'] as $sec)@include('finance.reports._section', ['sec' => $sec])@endforeach
    <tr class="row-total fs-6"><td>{{ $r['net'] >= 0 ? 'صافي الربح' : 'صافي الخسارة' }}</td><td class="num text-end {{ $r['net'] < 0 ? 'text-danger' : 'text-success' }}">{{ $m($r['net']) }}</td></tr>
</table>
</div>
<div class="small text-muted mt-2" style="max-width:760px">المبالغ بالدينار من دفتر الأستاذ مباشرة. لا يدخل فيها قيد إقفال السنة. للدقة في آخر الشهر: أعد تقييم الدولار وسوِّ الجرد قبل القراءة.</div>
@endsection
