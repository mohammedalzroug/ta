@extends('layouts.app')
@section('title', 'استلام '.$inv->number)
@section('content')
@php
    $qty = $inv->totalQty();
    $perUnit = $qty ? (int) round(\App\Support\Money::toMinor($inv->costs_base) / $qty) : 0;
@endphp
<x-page-header :title="'استلام البضاعة — '.$inv->number" />
<div class="alert alert-info small py-2">
    تكاليف الشحن <b class="num">{{ money($inv->costs_base) }}</b> على <b class="num">{{ $qty }}</b> قطعة ← <b class="num">{{ money(\App\Support\Money::fromMinor($perUnit)) }}</b> للقطعة (حسب الكمية).
    عند الاستلام: مدين مخزون الفرع / دائن بضاعة في الطريق بمبلغ <b class="num">{{ money(\App\Support\Money::fromMinor(\App\Support\Money::toMinor($inv->subtotal_base) + \App\Support\Money::toMinor($inv->costs_base))) }}</b>.
    @if ($inv->costs->isEmpty())<div class="text-danger mt-1"><i class="bi bi-exclamation-triangle"></i> لم تُضف أي تكاليف شحن. إن كان هناك شحن أو تخليص <a href="{{ route('purchases.show', $inv) }}">أضفه أولاً</a>.</div>@endif
</div>
<form method="POST" action="{{ route('purchases.receive.store', $inv) }}" onsubmit="return confirm('استلام البضاعة وإدخالها للمخزون؟ لا يمكن إضافة تكاليف بعدها.')">
    @csrf
    <div class="card p-3 mb-3"><div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label">تاريخ الاستلام</label><input type="date" class="form-control" name="received_date" value="{{ old('received_date', now()->toDateString()) }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">مستودع الاستلام</label>
            <select class="form-select" name="warehouse_id">@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id', $inv->warehouse_id) == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
    </div></div>
    <div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm mb-0 align-middle">
        <thead><tr><th>الصنف</th><th class="num d-none d-md-table-cell">الكمية</th><th class="num d-none d-md-table-cell">السعر بالدينار</th><th class="num d-none d-md-table-cell">+ شحن للقطعة</th><th class="num">تكلفة القطعة</th><th style="width:7.5rem">سعر بيع جديد</th></tr></thead>
        <tbody>
        @foreach ($inv->lines as $i => $l)
            @php $total = \App\Support\Money::toMinor($l->line_base) + $shares[$i]; @endphp
            <tr>
                <td><span data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</span><div class="small text-muted d-md-none"><span class="num">{{ $l->qty }}</span> × <span class="num">{{ amount(\App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($l->line_base) / $l->qty))) }}</span> + شحن <span class="num">{{ amount(\App\Support\Money::fromMinor((int) round($shares[$i] / $l->qty))) }}</span></div>
                    <div class="small text-muted">البيع الحالي: <span class="num">{{ amount($l->item->sale_price) }}</span></div></td>
                <td class="num d-none d-md-table-cell">{{ $l->qty }}</td>
                <td class="num d-none d-md-table-cell">{{ amount(\App\Support\Money::fromMinor((int) round(\App\Support\Money::toMinor($l->line_base) / $l->qty))) }}</td>
                <td class="num d-none d-md-table-cell">{{ amount(\App\Support\Money::fromMinor((int) round($shares[$i] / $l->qty))) }}</td>
                <td class="num fw-bold">{{ amount(\App\Support\Money::fromMinor((int) round($total / $l->qty))) }}</td>
                <td><input class="form-control form-control-sm num" name="sale_prices[{{ $l->id }}]" value="{{ old('sale_prices.'.$l->id) }}" placeholder="{{ amount($l->item->sale_price) }}" inputmode="decimal"></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div></div>
    <div class="d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-box-arrow-in-down"></i> استلام وإدخال للمخزون</button><a href="{{ route('purchases.show', $inv) }}" class="btn btn-light">رجوع</a></div>
</form>
@endsection
