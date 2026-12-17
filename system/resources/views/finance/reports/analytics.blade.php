@extends('layouts.app')
@section('title', 'التحليلات')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); @endphp
<x-page-header title="التحليلات" />
<form class="card p-2 mb-3"><div class="row g-2 align-items-end">@include('reports._filters')<div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div></div></form>

<div class="row g-3 mb-3">
    @foreach ([['صافي المبيعات', $m($kpi['sales']), 'bi-graph-up-arrow', 'green'], ['مجمل الربح', $m($kpi['gross']), 'bi-coin', 'teal'], ['عدد الفواتير', $kpi['invoices'], 'bi-receipt', 'blue'], ['متوسط الفاتورة', $m($kpi['avg']), 'bi-calculator', 'purple'], ['المرتجعات', $m($kpi['returns']), 'bi-arrow-return-right', 'red']] as [$l, $v, $ic, $c])
        <div class="col-6 col-md-4 col-xl"><div class="card kpi p-3 h-100">
            <div class="d-flex align-items-center gap-2"><span class="kpi-ic {{ $c }}"><i class="bi {{ $ic }}"></i></span><span class="small text-muted">{{ $l }}</span></div>
            <div class="fs-5 fw-bold num mt-1">{{ $v }}</div></div></div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-xl-8"><div class="card p-3 h-100">
        <div class="fw-semibold">صافي المبيعات اليومي <span class="small text-muted fw-normal">(بعد المرتجعات، بالألف دينار في المحور)</span></div>
        <x-column-chart :rows="$daily" :labels="array_map(fn ($d) => substr($d, 5), array_keys($daily))" name="صافي المبيعات" />
    </div></div>
    <div class="col-xl-4"><div class="card p-3 h-100"><div class="fw-semibold mb-2">حسب طريقة الدفع</div><x-bar-list :rows="$methods->all()" /></div></div>

    <div class="col-xl-6"><div class="card p-3 h-100"><div class="fw-semibold mb-2">المبيعات حسب القسم</div><x-bar-list :rows="$byCat->all()" /></div></div>
    <div class="col-xl-6"><div class="card p-3 h-100">
        <div class="fw-semibold">صافي الربح الشهري <span class="small text-muted fw-normal">(من قائمة الدخل؛ الأحمر خسارة)</span></div>
        @if ($monthly)<x-column-chart :rows="array_map(fn ($r) => $r['net'], $monthly)" name="صافي الربح" :height="200" />@else<div class="text-muted small">لا توجد بيانات</div>@endif
    </div></div>

    @if (count($byBranch) > 1)<div class="col-xl-4"><div class="card p-3 h-100"><div class="fw-semibold mb-2">حسب الفرع</div><x-bar-list :rows="$byBranch->all()" /></div></div>@endif
    <div class="{{ count($byBranch) > 1 ? 'col-xl-8' : 'col-12' }}"><div class="card h-100"><div class="card-header bg-white fw-semibold">الأصناف الأكثر مبيعاً</div><div class="table-responsive">
        <table class="table table-sm mb-0"><thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">المبيعات</th>@can('inventory.costs')<th class="num">الربح</th><th class="num">الهامش</th>@endcan</tr></thead>
            @forelse ($topItems as $t)<tr><td>{{ $t['name'] }}</td><td class="num">{{ $t['qty'] }}</td><td class="num">{{ $m($t['sales']) }}</td>
                @can('inventory.costs')<td class="num">{{ $m($t['profit']) }}</td><td class="num small text-muted">{{ $t['sales'] ? round($t['profit'] / $t['sales'] * 100) : 0 }}%</td>@endcan</tr>
            @empty<tr><td colspan="5" class="text-muted text-center small py-3">لا يوجد</td></tr>@endforelse
        </table></div></div></div>
</div>
@endsection
