@extends('layouts.app')
@section('title', 'فواتير المشتريات')
@section('content')
<x-page-header title="فواتير المشتريات">
    @can('purchases.local')<a href="{{ route('purchases.create', 'local') }}" class="btn btn-brand"><i class="bi bi-cart-plus"></i> محلية</a>@endcan
    @can('purchases.import')<a href="{{ route('purchases.create', 'import') }}" class="btn btn-outline-secondary"><i class="bi bi-airplane"></i> استيراد</a>@endcan
</x-page-header>
@if ($inTransit)
    <a href="{{ route('purchases.index', ['status' => 'in_transit']) }}" class="alert alert-warning d-block small py-2 text-decoration-none"><i class="bi bi-truck"></i> {{ $inTransit }} فاتورة استيراد في الطريق بانتظار الاستلام</a>
@endif
<form class="card p-2 mb-2">
    <div class="row g-2">
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="kind"><option value="">كل الأنواع</option>@foreach (\App\Models\PurchaseInvoice::KINDS as $k => [$l])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="status"><option value="">كل الحالات</option>@foreach (\App\Models\PurchaseInvoice::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-10 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="رقم الفاتورة أو رقم فاتورة المورد"></div>
        <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th>الحالة</th><th class="num">الإجمالي</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
        <tr onclick="location='{{ route('purchases.show', $i) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('purchases.show', $i) }}">{{ $i->number }}</a></td>
            <td class="num">{{ $i->invoice_date->format('Y-m-d') }}</td>
            <td class="small">{{ $i->partyName() }}<div class="text-muted d-md-none">{{ $i->warehouse->name }}</div></td>
            <td><span class="badge {{ $i->inTransit() ? 'text-bg-warning' : ($i->isCancelled() ? 'text-bg-danger' : 'text-bg-light border') }}">{{ $i->statusLabel() }}</span>
                <div class="small text-muted">{{ $i->payment_type === 'cash' ? 'نقداً' : 'آجل' }}</div></td>
            <td class="num">{{ money($i->subtotal, $i->currency_code) }}@if ($i->currency_code === 'USD')<div class="small text-muted">{{ money($i->subtotal_base) }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا توجد فواتير</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $invoices->links() }}</div>
@endsection
