@extends('layouts.app')
@section('title', $shiftOnly ? 'فواتيري اليوم' : 'فواتير المبيعات')
@section('content')
<x-page-header :title="$shiftOnly ? 'فواتيري اليوم' : 'فواتير المبيعات'">
    @can('sales.pos')<a href="{{ route('sales.create', 'pos') }}" class="btn btn-brand"><i class="bi bi-cart-check"></i> نقطة البيع</a>@endcan
    @can('sales.wholesale')<a href="{{ route('sales.create', 'wholesale') }}" class="btn btn-outline-secondary"><i class="bi bi-truck"></i> جملة</a>@endcan
</x-page-header>
@if ($shiftOnly)<div class="alert alert-light small py-2">تعرض فواتيرك في الوردية الحالية فقط (اليوم): <b class="num">{{ $invoices->total() }}</b> فاتورة.</div>@endif
<form class="card p-2 mb-2"><div class="row g-2">
    <div class="col-12 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="رقم الفاتورة، اسم أو هاتف الزبون، IMEI"></div>
    @unless ($shiftOnly)<div class="col-5 col-md-2"><input type="date" class="form-control form-control-sm" name="date" value="{{ request('date') }}"></div>@endunless
    <div class="col-5 col-md-2"><select class="form-select form-select-sm" name="kind"><option value="">الكل</option>@foreach (\App\Models\SalesInvoice::KINDS as $k => [$l])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th class="d-none d-md-table-cell">التاريخ</th><th>الزبون</th><th class="d-none d-md-table-cell">الدفع</th><th class="d-none d-md-table-cell">البائع</th><th class="num">القيمة</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
        <tr onclick="location='{{ route('sales.show', $i) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('sales.show', $i) }}">{{ $i->number }}</a><div class="small text-muted d-md-none">{{ $i->invoice_date->format('Y-m-d') }}</div></td>
            <td class="num d-none d-md-table-cell">{{ $i->invoice_date->format('Y-m-d') }}</td>
            <td class="small">{{ $i->partyName() }}<div class="d-md-none text-muted">{{ $i->paymentSummary() }}</div></td>
            <td class="small d-none d-md-table-cell">{{ $i->paymentSummary() }}</td>
            <td class="small d-none d-md-table-cell">{{ $i->seller?->name }}</td>
            <td class="num fw-semibold">{{ money($i->total, $i->currency_code) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد فواتير</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $invoices->links() }}</div>
@endsection
