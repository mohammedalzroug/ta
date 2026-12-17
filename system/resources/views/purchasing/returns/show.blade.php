@extends('layouts.app')
@section('title', $ret->number)
@section('content')
@php
    $usd = $ret->currency_code === 'USD';
    $d = $usd ? 2 : 3;
    $showCost = auth()->user()->can('inventory.costs');
@endphp
<x-page-header :title="'مردود مشتريات — '.$ret->number">
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>
</x-page-header>
<div class="card p-3 mb-3">
    <div class="row g-2 small">
        <div class="col-12"><span class="badge text-bg-success">مرحّل</span> <span class="badge text-bg-light border">{{ $ret->refundLabel() }}</span></div>
        <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $ret->return_date->format('Y-m-d') }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">الفاتورة:</span> @if ($ret->invoice)<a href="{{ route('purchases.show', $ret->invoice) }}" class="num fw-semibold">{{ $ret->invoice->number }}</a>@else<span class="text-muted">مردود حر</span>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">المورد:</span> @if ($ret->supplier)<a href="{{ route('suppliers.show', $ret->supplier) }}"><b>{{ $ret->supplier->name }}</b></a>@else<b>{{ $ret->partyName() }}</b>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">المستودع:</span> <b>{{ $ret->warehouse->name }}</b></div>
        @if ($ret->refundAccount)<div class="col-6 col-md-3"><span class="text-muted">استُلم في:</span> {{ $ret->refundAccount->name }}</div>@endif
        @if ($usd)<div class="col-6 col-md-3"><span class="text-muted">سعر الصرف:</span> <span class="num">{{ rtrim(rtrim($ret->fx_rate, '0'), '.') }}</span></div>@endif
        <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $ret->creator?->name }}</div>
        @if ($ret->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $ret->notes }}</div>@endif
        @if ($ret->journalEntry)<div class="col-12"><span class="text-muted">القيد:</span>
            @can('journal.view')<a href="{{ route('journal.show', $ret->journalEntry) }}" class="num">{{ $ret->journalEntry->number }}</a>@else<span class="num">{{ $ret->journalEntry->number }}</span>@endcan</div>@endif
    </div>
</div>
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">السعر {{ $usd ? '$' : '' }}</th><th class="num">القيمة {{ $usd ? '$' : '' }}</th>
        @if ($showCost)<th class="num d-none d-md-table-cell">تكلفة المخزون</th>@endif</tr></thead>
    <tbody>
    @foreach ($ret->lines as $l)
        <tr><td><a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a>
                @if ($l->imei)<div class="small text-muted num">IMEI: {{ $l->imei }}</div>@endif</td>
            <td class="num">{{ $l->qty }}</td><td class="num">{{ amount($l->unit_price, $d) }}</td><td class="num">{{ amount($l->line_total, $d) }}</td>
            @if ($showCost)<td class="num d-none d-md-table-cell">{{ amount($l->cost) }}</td>@endif</tr>
    @endforeach
    <tr class="row-total"><td>المجموع</td><td class="num">{{ $ret->lines->sum('qty') }}</td><td></td><td class="num">{{ money($ret->total, $ret->currency_code) }}</td>
        @if ($showCost)<td class="num d-none d-md-table-cell">{{ amount($ret->cost_total) }}</td>@endif</tr>
    </tbody>
</table>
</div></div>
<div class="row g-2"><div class="col-md-6 ms-auto"><div class="card p-3">
    <div class="d-flex justify-content-between"><span>{{ $ret->refund_type === 'cash' ? 'المبلغ المسترد' : 'المخصوم من حساب المورد' }}</span><b class="num">{{ money($ret->total, $ret->currency_code) }}</b></div>
    @if ($usd)<div class="d-flex justify-content-between small"><span>بالدينار</span><span class="num">{{ money($ret->total_base) }}</span></div>@endif
    @if ($showCost)
        <div class="d-flex justify-content-between small"><span>تكلفة المخزون المرتجع</span><span class="num">{{ money($ret->cost_total) }}</span></div>
        @if ((float) $ret->diff != 0)<div class="d-flex justify-content-between small {{ $ret->diff > 0 ? 'text-danger' : 'text-success' }}"><span>{{ $ret->diff > 0 ? 'خسارة (نصيب الشحن غالباً)' : 'ربح' }}</span><span class="num">{{ money(abs($ret->diff)) }}</span></div>@endif
    @endif
</div></div></div>
@endsection
