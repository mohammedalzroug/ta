@extends('layouts.app')
@section('title', 'العملاء')
@section('content')
<x-page-header title="العملاء">
    @can('customers.manage')<a href="{{ route('customers.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> عميل جديد</a>@endcan
</x-page-header>
<form class="card p-2 mb-2">
    <div class="row g-2">
        <div class="col-7 col-md-5"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="الاسم أو الهاتف أو الرمز"></div>
        <div class="col-3 col-md-2"><select class="form-select form-select-sm" name="currency"><option value="">الكل</option><option value="LYD" @selected(request('currency') === 'LYD')>دينار</option><option value="USD" @selected(request('currency') === 'USD')>دولار</option></select></div>
        <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>العميل</th><th class="d-none d-md-table-cell">الهاتف</th><th>العملة</th><th class="num">الرصيد (لنا عليه)</th></tr></thead>
    <tbody>
    @forelse ($customers as $s)
        @php $b = $balances[$s->id]; @endphp
        <tr onclick="location='{{ route('customers.show', $s) }}'" style="cursor:pointer" class="{{ $s->is_active ? '' : 'text-muted' }}">
            <td><a href="{{ route('customers.show', $s) }}">{{ $s->name }}</a> <span class="small text-muted">{{ $s->code }}</span>
                <div class="small text-muted d-md-none num">{{ $s->phone }}</div>@unless ($s->is_active)<span class="badge text-bg-secondary">موقوف</span>@endunless</td>
            <td class="num d-none d-md-table-cell">{{ $s->phone }}</td>
            <td><span class="badge {{ $s->isForeign() ? 'text-bg-success' : 'text-bg-light border' }}">{{ $s->isForeign() ? 'دولار' : 'دينار' }}</span></td>
            <td class="num fw-semibold {{ \App\Support\Money::toMinor($b['amount']) > 0 ? 'text-danger' : '' }}">{{ money($b['amount'], $s->currency_code) }}
                @if ($s->credit_limit)<div class="small text-muted fw-normal">السقف {{ amount($s->credit_limit, $s->isForeign() ? 2 : 3) }}</div>@endif
                @if ($s->isForeign())<div class="small text-muted fw-normal">{{ money($b['base']) }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="4" class="text-center text-muted py-4">لا يوجد عملاء</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $customers->links() }}</div>
@endsection
