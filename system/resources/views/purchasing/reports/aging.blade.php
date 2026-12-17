@extends('layouts.app')
@section('title', 'أعمار ديون الموردين')
@section('content')
<x-page-header title="أعمار ديون الموردين"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-2 no-print"><div class="row g-2 align-items-end">
    <div class="col-8 col-md-3"><label class="small text-muted">حتى تاريخ</label><input type="date" class="form-control form-control-sm" name="as_of" value="{{ $asOf }}"></div>
    <div class="col-4 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="small text-muted mb-2">العمر من تاريخ الفاتورة، والسداد يُطبَّق على الأقدم أولاً. "متأخر" = تجاوز تاريخ الاستحقاق.</div>
@foreach (['LYD' => 'موردون بالدينار', 'USD' => 'موردون بالدولار'] as $cur => $title)
    @php $list = collect($rows)->filter(fn ($r) => $r['supplier']->currency_code === $cur); $d = $cur === 'USD' ? 2 : 3; @endphp
    @continue($list->isEmpty())
    <div class="card mb-3">
        <div class="card-header bg-white fw-bold">{{ $title }}</div>
        <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <thead><tr><th>المورد</th>@foreach (\App\Services\Purchasing\SupplierService::AGING as $label)<th class="num">{{ $label }}</th>@endforeach<th class="num">الإجمالي</th><th class="num">متأخر</th></tr></thead>
            <tbody>
            @foreach ($list as $r)
                <tr>
                    <td><a href="{{ route('suppliers.show', $r['supplier']) }}">{{ $r['supplier']->name }}</a></td>
                    @foreach (\App\Services\Purchasing\SupplierService::AGING as $k => $label)<td class="num {{ $k === 'over_90' && \App\Support\Money::toMinor($r['aging']['buckets'][$k]) > 0 ? 'text-danger fw-bold' : '' }}">{{ amount($r['aging']['buckets'][$k], $d, true) }}</td>@endforeach
                    <td class="num fw-bold">{{ amount($r['aging']['total'], $d) }}</td>
                    <td class="num text-danger">{{ amount($r['aging']['overdue'], $d, true) }}</td>
                </tr>
            @endforeach
            <tr class="row-total"><td>المجموع</td>@foreach (array_keys(\App\Services\Purchasing\SupplierService::AGING) as $k)<td class="num">{{ amount(\App\Support\Money::fromMinor($totals[$cur][$k] ?? 0), $d) }}</td>@endforeach
                <td class="num">{{ amount(\App\Support\Money::fromMinor($totals[$cur]['total'] ?? 0), $d) }}</td><td class="num">{{ amount(\App\Support\Money::fromMinor($totals[$cur]['overdue'] ?? 0), $d) }}</td></tr>
            </tbody>
        </table></div>
    </div>
@endforeach
@if (! $rows)<div class="text-center text-muted py-5">لا توجد ديون مستحقة للموردين.</div>@endif
@endsection
