@extends('layouts.app')
@section('title', $ret->number)
@section('content')
@php $usd = $ret->currency_code === 'USD'; $d = $usd ? 2 : 3; $showCost = auth()->user()->can('inventory.costs'); @endphp
<x-page-header :title="'مرتجع مبيعات — '.$ret->number"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-12"><span class="badge text-bg-success">مرحّل</span> <span class="badge text-bg-light border">{{ $ret->refundLabel() }}</span></div>
    <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $ret->return_date->format('Y-m-d') }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">الفاتورة:</span> @if ($ret->invoice)<a href="{{ route('sales.show', $ret->invoice) }}" class="num fw-semibold">{{ $ret->invoice->number }}</a>@else<span class="text-muted">مرتجع حر</span>@endif</div>
    <div class="col-6 col-md-3"><span class="text-muted">الزبون:</span> @if ($ret->customer)<a href="{{ route('customers.show', $ret->customer) }}"><b>{{ $ret->customer->name }}</b></a>@else<b>{{ $ret->partyName() }}</b>@endif</div>
    <div class="col-6 col-md-3"><span class="text-muted">المستودع:</span> {{ $ret->warehouse->name }}</div>
    @if ($ret->refundAccount)<div class="col-6 col-md-3"><span class="text-muted">دُفع من:</span> {{ $ret->refundAccount->name }}</div>@endif
    <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $ret->creator?->name }}</div>
    @if ($ret->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $ret->notes }}</div>@endif
    @if ($ret->journalEntry)<div class="col-12"><span class="text-muted">القيد:</span> @can('journal.view')<a href="{{ route('journal.show', $ret->journalEntry) }}" class="num">{{ $ret->journalEntry->number }}</a>@else<span class="num">{{ $ret->journalEntry->number }}</span>@endcan</div>@endif
</div></div>
<div class="card mb-3"><div class="table-responsive"><table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">السعر</th><th class="num">القيمة</th>@if ($showCost)<th class="num d-none d-md-table-cell">التكلفة</th>@endif</tr></thead>
    <tbody>
    @foreach ($ret->lines as $l)
        <tr><td><a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a>@if ($l->imei)<div class="small text-muted num">IMEI: {{ $l->imei }}</div>@endif
            @if ($l->defective)<div><span class="badge text-bg-{{ \App\Models\SalesReturnLine::DEFECT[$l->defect_status][1] ?? 'secondary' }} fw-normal"><i class="bi bi-tools"></i> معطوب — {{ \App\Models\SalesReturnLine::DEFECT[$l->defect_status][0] ?? '' }}</span>
                @can('stock.adjust')@if ($l->defect_status === 'pending')<a class="small" href="{{ route('defective.index') }}">القرار</a>@endif @endcan</div>@endif</td>
            <td class="num">{{ $l->qty }}</td><td class="num">{{ amount($l->unit_price, $d) }}</td><td class="num">{{ amount($l->line_total, $d) }}</td>
            @if ($showCost)<td class="num d-none d-md-table-cell">{{ amount($l->cost) }}</td>@endif</tr>
    @endforeach
    <tr class="row-total"><td>المجموع</td><td class="num">{{ $ret->lines->sum('qty') }}</td><td></td><td class="num">{{ money($ret->total, $ret->currency_code) }}</td>@if ($showCost)<td class="num d-none d-md-table-cell">{{ amount($ret->cost_total) }}</td>@endif</tr>
    </tbody>
</table></div></div>
<div class="card p-3" style="max-width:420px"><div class="d-flex justify-content-between"><span>{{ $ret->refund_type === 'cash' ? 'المبلغ المردود للزبون' : 'المقيَّد لصالح العميل' }}</span><b class="num">{{ money($ret->total, $ret->currency_code) }}</b></div>
    @if ($usd)<div class="d-flex justify-content-between small text-muted"><span>بالدينار</span><span class="num">{{ money($ret->total_base) }}</span></div>@endif</div>
@endsection
