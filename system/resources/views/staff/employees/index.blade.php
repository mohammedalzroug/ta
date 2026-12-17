@extends('layouts.app')
@php $techs = request()->boolean('technicians'); @endphp
@section('title', $techs ? 'الفنيون' : 'الموظفون')
@section('content')
<x-page-header :title="$techs ? 'الفنيون ونسبهم' : 'الموظفون'">
    @can('employees.manage')
        <a href="{{ route('commission-rules.index') }}" class="btn btn-outline-secondary"><i class="bi bi-percent"></i> قواعد العمولة</a>
        <a href="{{ route('employees.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> موظف جديد</a>
    @endcan
</x-page-header>
@if ($techs)<div class="alert alert-light border small py-2"><i class="bi bi-info-circle"></i> نسبة الفني من الصيانة والتركيب تُعدّل من «تعديل» في بطاقة الموظف (خيار «فني» ونسبته). <a href="{{ route('employees.index') }}">كل الموظفين</a></div>@endif
<form class="card p-2 mb-2">
    @if ($techs)<input type="hidden" name="technicians" value="1">@endif
    <div class="row g-2">
        <div class="col-9 col-md-5"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="الاسم أو الهاتف أو الرمز"></div>
        <div class="col-3 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الموظف</th><th class="d-none d-md-table-cell">الفرع</th><th class="num">المرتب</th><th class="num">مستحق له</th><th class="num">سلف</th><th class="num d-none d-md-table-cell">عجز</th><th class="num d-none d-md-table-cell">دينه كعميل</th></tr></thead>
    <tbody>
    @forelse ($employees as $e)
        @php $b = $balances[$e->id]; @endphp
        <tr onclick="location='{{ route('employees.show', $e) }}'" style="cursor:pointer" class="{{ $e->is_active ? '' : 'text-muted' }}">
            <td><a href="{{ route('employees.show', $e) }}">{{ $e->name }}</a> <span class="small text-muted">{{ $e->code }}</span>
                @if ($e->is_technician)<span class="badge text-bg-info">فني {{ (float) $e->technician_rate }}%</span>@endif
                @unless ($e->is_active)<span class="badge text-bg-secondary">موقوف</span>@endunless
                <div class="small text-muted">{{ $e->job_title }}@if ($e->user) · <i class="bi bi-person-badge"></i> {{ $e->user->username }}@endif</div></td>
            <td class="d-none d-md-table-cell">{{ $e->branch?->name ?? 'كل الفروع' }}</td>
            <td class="num">{{ amount($e->base_salary) }}</td>
            <td class="num fw-semibold">{{ amount($b['payable']) }}</td>
            <td class="num">{{ amount($b['advances']) }}</td>
            <td class="num d-none d-md-table-cell">{{ amount($b['shortages']) }}</td>
            <td class="num d-none d-md-table-cell">{{ amount($b['customer']) }}</td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-center text-muted py-4">لا يوجد موظفون</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
@endsection
