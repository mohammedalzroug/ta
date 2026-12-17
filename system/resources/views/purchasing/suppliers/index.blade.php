@extends('layouts.app')
@section('title', 'الموردون')
@section('content')
<x-page-header title="الموردون">
    @can('suppliers.manage')<a href="{{ route('suppliers.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> مورد جديد</a>@endcan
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
    <thead><tr><th>المورد</th><th class="d-none d-md-table-cell">الهاتف</th><th>العملة</th><th class="num">الرصيد (علينا)</th></tr></thead>
    <tbody>
    @forelse ($suppliers as $s)
        @php $b = $balances[$s->id]; @endphp
        <tr onclick="location='{{ route('suppliers.show', $s) }}'" style="cursor:pointer" class="{{ $s->is_active ? '' : 'text-muted' }}">
            <td><a href="{{ route('suppliers.show', $s) }}">{{ $s->name }}</a> <span class="small text-muted">{{ $s->code }}</span>
                <div class="small text-muted d-md-none num">{{ $s->phone }}</div>@unless ($s->is_active)<span class="badge text-bg-secondary">موقوف</span>@endunless</td>
            <td class="num d-none d-md-table-cell">{{ $s->phone }}</td>
            <td><span class="badge {{ $s->isForeign() ? 'text-bg-success' : 'text-bg-light border' }}">{{ $s->isForeign() ? 'دولار' : 'دينار' }}</span></td>
            <td class="num fw-semibold {{ \App\Support\Money::toMinor($b['amount']) < 0 ? 'text-success' : '' }}">{{ money($b['amount'], $s->currency_code) }}
                @if ($s->isForeign())<div class="small text-muted fw-normal">{{ money($b['base']) }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="4" class="text-center text-muted py-4">لا يوجد موردون</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $suppliers->links() }}</div>
@endsection
