@extends('layouts.app')
@section('title', 'تقرير المرتبات')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); $byEmp = $lines->groupBy('employee_id'); $colTotals = []; @endphp
<x-page-header :title="'تقرير المرتبات — '.$year"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-3 no-print"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label">السنة</label><input type="number" class="form-control form-control-sm" name="year" value="{{ $year }}"></div>
    <div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</div></form>
<div class="card mb-3"><div class="card-header bg-white fw-semibold">صافي المرتب لكل موظف حسب الشهر (الكشوف المرحّلة)</div><div class="table-responsive">
<table class="table table-sm table-hover mb-0">
    <thead><tr><th>الموظف</th>@foreach ($months as $mo)<th class="num">{{ substr($mo, 5) }}</th>@endforeach<th class="num">الإجمالي</th><th class="num">الاستقطاعات</th><th class="num">الصافي</th></tr></thead>
    <tbody>
    @forelse ($byEmp as $g)
        @php $e = $g->first()->employee; @endphp
        <tr><td class="text-nowrap"><a href="{{ route('employees.show', $e) }}">{{ $e->name }}</a></td>
            @foreach ($months as $mo)@php $l = $g->first(fn ($x) => $x->payroll->month === $mo); $colTotals[$mo] = ($colTotals[$mo] ?? 0) + ($l ? \App\Support\Money::toMinor($l->net) : 0); @endphp
                <td class="num">{{ $l ? $m(\App\Support\Money::toMinor($l->net)) : '' }}</td>@endforeach
            <td class="num">{{ $m($g->sum(fn ($l) => \App\Support\Money::toMinor($l->gross))) }}</td>
            <td class="num">{{ $m($g->sum(fn ($l) => \App\Support\Money::toMinor($l->deductions()))) }}</td>
            <td class="num fw-semibold">{{ $m($g->sum(fn ($l) => \App\Support\Money::toMinor($l->net))) }}</td></tr>
    @empty<tr><td colspan="16" class="text-center text-muted py-4">لا توجد كشوف مرحّلة في السنة</td></tr>@endforelse
    <tr class="row-total"><td>المجموع</td>@foreach ($months as $mo)<td class="num">{{ $m($colTotals[$mo] ?? 0) }}</td>@endforeach
        <td class="num">{{ $m($lines->sum(fn ($l) => \App\Support\Money::toMinor($l->gross))) }}</td><td class="num">{{ $m($lines->sum(fn ($l) => \App\Support\Money::toMinor($l->deductions()))) }}</td><td class="num">{{ $m($lines->sum(fn ($l) => \App\Support\Money::toMinor($l->net))) }}</td></tr>
    </tbody>
</table></div></div>
<div class="card"><div class="card-header bg-white fw-semibold">مكونات كشوف السنة</div><div class="table-responsive">
<table class="table table-sm mb-0">
    <thead><tr><th>الشهر</th><th>الحالة</th><th class="num">الأساسي</th><th class="num">مكافآت</th><th class="num">عمولات</th><th class="num">نصيب الفنيين</th><th class="num">سلف</th><th class="num">عجز</th><th class="num">مشتريات</th><th class="num">جزاءات</th><th class="num">الصافي</th></tr></thead>
    @foreach ($payrolls as $p)
        @php $pl = $lines->where('payroll_id', $p->id); $s = fn ($k) => $m($pl->sum(fn ($l) => \App\Support\Money::toMinor($l->{$k}))); @endphp
        <tr><td>@can('payroll.manage')<a href="{{ route('payroll.show', $p) }}" class="num">{{ $p->month }}</a>@else<span class="num">{{ $p->month }}</span>@endcan</td><td class="small">{{ $p->statusLabel() }}</td>
            @if ($p->status === 'draft')<td colspan="9" class="small text-muted">مسودة — لا تدخل في التقرير</td>@else
            @foreach (['base_salary', 'bonus', 'commissions', 'technician_shares', 'advance_deduction', 'shortage_deduction', 'customer_deduction', 'penalty', 'net'] as $k)<td class="num">{{ $s($k) }}</td>@endforeach @endif</tr>
    @endforeach
</table></div></div>
@endsection
