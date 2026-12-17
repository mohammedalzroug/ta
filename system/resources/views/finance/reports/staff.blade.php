@extends('layouts.app')
@section('title', 'الفنيون والعمولات')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); @endphp
<x-page-header title="الفنيون والعمولات والورديات"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-3 no-print"><div class="row g-2 align-items-end">@include('reports._filters')<div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div></div></form>
<div class="row g-3">
<div class="col-lg-7"><div class="card mb-3"><div class="card-header bg-white fw-semibold">حسب الموظف</div><div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead><tr><th>الموظف</th><th class="num">خدمات</th><th class="num">إيرادها</th><th class="num">نصيبه</th><th class="num">مبيعات العمولة</th><th class="num">العمولة</th><th class="num">المستحق</th></tr></thead>
        @forelse ($byEmp as $id => $r)
            <tr><td>{{ $employees[$id]->name ?? 'بدون فني' }}</td>
                <td class="num">{{ $r['services']['n'] ?? '' }}</td><td class="num">{{ isset($r['services']) ? $m($r['services']['revenue']) : '' }}</td><td class="num">{{ isset($r['services']) ? $m($r['services']['share']) : '' }}</td>
                <td class="num">{{ isset($r['commission']) ? $m($r['commission']['sales']) : '' }}</td><td class="num">{{ isset($r['commission']) ? $m($r['commission']['amount']) : '' }}</td>
                <td class="num fw-semibold">{{ $m(($r['services']['share'] ?? 0) + ($r['commission']['amount'] ?? 0)) }}</td></tr>
        @empty<tr><td colspan="7" class="text-center text-muted py-3">لا يوجد</td></tr>@endforelse
    </table></div></div>
    <div class="card"><div class="card-header bg-white fw-semibold">الخدمات حسب النوع</div>
        <table class="table table-sm mb-0"><thead><tr><th>النوع</th><th class="num">العدد</th><th class="num">الإيراد</th><th class="num">نصيب الفنيين</th><th class="num">صافي المحل</th></tr></thead>
            @foreach ($byType as $t)<tr><td>{{ $t['label'] }}</td><td class="num">{{ $t['n'] }}</td><td class="num">{{ $m($t['revenue']) }}</td><td class="num">{{ $m($t['share']) }}</td><td class="num fw-semibold">{{ $m($t['revenue'] - $t['share']) }}</td></tr>@endforeach
        </table></div>
</div>
<div class="col-lg-5"><div class="card"><div class="card-header bg-white fw-semibold">الورديات المقفلة وفروقات الصندوق</div><div class="table-responsive">
    <table class="table table-sm mb-0"><thead><tr><th>الوردية</th><th>الموظف</th><th class="num">الفرق</th></tr></thead>
        @forelse ($shifts as $s)
            @php $d = \App\Support\Money::toMinor($s->difference); @endphp
            <tr><td><a href="{{ route('shifts.show', $s) }}" class="num">{{ $s->number }}</a><div class="small text-muted num">{{ $s->close_date?->format('Y-m-d') }}</div></td><td>{{ $s->user->name }}</td>
                <td class="num {{ $d < 0 ? 'text-danger' : ($d > 0 ? 'text-success' : '') }}">{{ $d ? $m($d) : 'مطابق' }}</td></tr>
        @empty<tr><td colspan="3" class="text-center text-muted py-3">لا يوجد</td></tr>@endforelse
        <tr class="row-total"><td colspan="2">صافي الفروقات</td><td class="num">{{ $m($shifts->sum(fn ($s) => \App\Support\Money::toMinor($s->difference))) }}</td></tr>
    </table></div></div></div>
</div>
@endsection
