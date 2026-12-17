@extends('layouts.app')
@section('title', 'تقرير المصروفات')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); $colTotals = []; $grand = 0; @endphp
<x-page-header title="تقرير المصروفات">@can('vouchers.payment')<a href="{{ route('vouchers.create', 'payment') }}" class="btn btn-brand no-print"><i class="bi bi-plus-lg"></i> سند صرف</a>@endcan</x-page-header>
<form class="card p-2 mb-3 no-print"><div class="row g-2 align-items-end">@include('reports._filters')<div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div></div></form>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0">
    <thead><tr><th>المصروف</th>@foreach ($months as $mo)<th class="num">{{ $mo }}</th>@endforeach<th class="num">الإجمالي</th><th class="num">النسبة</th></tr></thead>
    @php $all = array_sum(array_map('array_sum', $data)); @endphp
    <tbody>
    @forelse ($accounts as $a)
        @php $row = $data[$a->id] ?? []; $t = array_sum($row); $grand += $t; @endphp
        <tr><td>@can('reports.ledger')<a href="{{ route('reports.ledger', ['account_id' => $a->id, 'from' => $from, 'to' => $to]) }}">{{ $a->name }}</a>@else{{ $a->name }}@endcan <span class="small text-muted">{{ $a->code }}</span></td>
            @foreach ($months as $mo)@php $colTotals[$mo] = ($colTotals[$mo] ?? 0) + ($row[$mo] ?? 0); @endphp<td class="num">{{ isset($row[$mo]) ? $m($row[$mo]) : '' }}</td>@endforeach
            <td class="num fw-semibold">{{ $m($t) }}</td><td class="num small text-muted">{{ $all ? round($t / $all * 100, 1) : 0 }}%</td></tr>
    @empty<tr><td colspan="{{ count($months) + 3 }}" class="text-center text-muted py-4">لا توجد مصروفات في الفترة</td></tr>@endforelse
    <tr class="row-total"><td>المجموع</td>@foreach ($months as $mo)<td class="num">{{ $m($colTotals[$mo] ?? 0) }}</td>@endforeach<td class="num">{{ $m($grand) }}</td><td></td></tr>
    </tbody>
</table></div></div>
<div class="small text-muted mt-2">كل حسابات المصروفات عدا تكلفة البضاعة المباعة (تظهر في قائمة الدخل)، ومنها المرتبات ونسب الفنيين والعمولات وعجز الصندوق.</div>
@endsection
