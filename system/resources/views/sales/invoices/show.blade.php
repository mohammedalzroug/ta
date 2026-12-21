@extends('layouts.app')
@section('title', $inv->number)
@section('content')
@php
    $usd = $inv->isUsd();
    $d = $usd ? 2 : 3;
    $showCost = auth()->user()->can('inventory.costs');
    $copyTargets = collect([
        ['sales.create', ['kind' => 'pos'], 'sales.pos', 'فاتورة مبيعات'],
        ['sales.create', ['kind' => 'wholesale'], 'sales.wholesale', 'فاتورة جملة'],
        ['stock-docs.create', ['type' => 'transfer'], 'stock.transfer', 'نقل بضاعة'],
    ])->filter(fn ($t) => auth()->user()->can($t[2]));
@endphp
<x-page-header :title="$inv->kindLabel().' — '.$inv->number">
    <a href="{{ route('sales.receipt', $inv) }}" target="_blank" class="btn btn-brand"><i class="bi bi-receipt"></i> إيصال</a>
    @can('sales.return')<a href="{{ route('sales-returns.create', ['invoice' => $inv->id]) }}" class="btn btn-outline-danger"><i class="bi bi-arrow-return-right"></i> مرتجع</a>@endcan
    @if ($copyTargets->isNotEmpty())
        <div class="dropdown">
            <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-copy"></i> نسخ إلى</button>
            <ul class="dropdown-menu">@foreach ($copyTargets as [$route, $params, $perm, $label])<li><a class="dropdown-item" href="{{ route($route, $params + ['copy' => 'sale:'.$inv->id]) }}">{{ $label }}</a></li>@endforeach</ul>
        </div>
    @endif
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>
</x-page-header>

<div class="card p-3 mb-3">
    <div class="row g-2 small">
        <div class="col-12"><span class="badge text-bg-success">مرحّلة</span> <span class="badge text-bg-light border">{{ $inv->paymentSummary() }}</span>
            @if ($usd)<span class="badge text-bg-light border">بالدولار @ <span class="num">{{ rtrim(rtrim($inv->fx_rate, '0'), '.') }}</span></span>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $inv->invoice_date->format('Y-m-d') }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">الزبون:</span> @if ($inv->customer)<a href="{{ route('customers.show', $inv->customer) }}"><b>{{ $inv->customer->name }}</b></a>@else<b>{{ $inv->partyName() }}</b> <span class="num">{{ $inv->customer_phone }}</span>@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted">المستودع:</span> {{ $inv->warehouse->name }}</div>
        <div class="col-6 col-md-3"><span class="text-muted">البائع:</span> {{ $inv->seller?->name }}@if ($inv->shift) · <span class="num">{{ $inv->shift->number }}</span>@endif</div>
        @if ($inv->due_date)<div class="col-6 col-md-3"><span class="text-muted">استحقاق الآجل:</span> <b class="num">{{ $inv->due_date->format('Y-m-d') }}</b></div>@endif
        @if ($inv->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $inv->notes }}</div>@endif
        @if ($inv->journalEntry)<div class="col-12"><span class="text-muted">القيد:</span> @can('journal.view')<a href="{{ route('journal.show', $inv->journalEntry) }}" class="num">{{ $inv->journalEntry->number }}</a>@else<span class="num">{{ $inv->journalEntry->number }}</span>@endcan</div>@endif
    </div>
</div>

<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">السعر</th><th class="num">الإجمالي</th>
        @if ($showCost)<th class="num d-none d-md-table-cell d-print-none">التكلفة</th><th class="num d-none d-md-table-cell d-print-none">الربح</th>@endif</tr></thead>
    <tbody>
    @foreach ($inv->lines as $l)
        <tr><td>@can('inventory.view')<a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a>@else{{ $l->item->name }}@endcan <span class="small text-muted">{{ $l->item->code }}</span>
                @if ($l->imei)<div class="small text-muted num">IMEI: {{ $l->imei }}</div>@endif
                @if ($l->warranty_until)<div class="small text-success"><i class="bi bi-shield-check"></i> ضمان حتى <span class="num">{{ $l->warranty_until->format('Y-m-d') }}</span></div>@endif</td>
            <td class="num">{{ $l->qty }}</td><td class="num">{{ amount($l->unit_price, $d) }}</td><td class="num">{{ amount($l->line_total, $d) }}</td>
            @if ($showCost)<td class="num d-none d-md-table-cell d-print-none">{{ amount($l->cost_total) }}</td>
                <td class="num d-none d-md-table-cell d-print-none">{{ amount(\App\Support\Money::fromMinor(\App\Support\Money::toMinor($l->line_base) - \App\Support\Money::toMinor($l->cost_total))) }}</td>@endif</tr>
    @endforeach
    @foreach ($inv->services as $sv)
        <tr><td><i class="bi bi-tools text-brand"></i> {{ $sv->description }} <span class="badge text-bg-light border">{{ $sv->typeLabel() }}</span>
                @if ($sv->employee)<div class="small text-muted">الفني: {{ $sv->employee->name }}@if ((float) $sv->share_amount > 0) — نصيبه <span class="num">{{ amount($sv->share_amount) }}</span> ({{ (float) $sv->share_rate }}%){{ $sv->share_paid ? ' — صُرف نقداً من الخزينة' : ' — مع المرتب' }}@endif</div>@endif</td>
            <td class="num">1</td><td class="num">{{ amount($sv->amount, $d) }}</td><td class="num">{{ amount($sv->amount, $d) }}</td>
            @if ($showCost)<td class="num d-none d-md-table-cell d-print-none">{{ amount($sv->share_amount) }}</td>
                <td class="num d-none d-md-table-cell d-print-none">{{ amount(\App\Support\Money::fromMinor(\App\Support\Money::toMinor($sv->net_total) - \App\Support\Money::toMinor($sv->share_amount))) }}</td>@endif</tr>
    @endforeach
    <tr class="row-total"><td>المجموع</td><td class="num">{{ $inv->totalQty() }}</td><td></td><td class="num">{{ amount($inv->subtotal, $d) }}</td>
        @if ($showCost)<td class="num d-none d-md-table-cell d-print-none">{{ amount($inv->cost_total) }}</td><td class="num d-none d-md-table-cell d-print-none">{{ amount(\App\Support\Money::fromMinor(\App\Support\Money::toMinor($inv->total_base) - \App\Support\Money::toMinor($inv->cost_total))) }}</td>@endif</tr>
    </tbody>
</table>
</div></div>

<div class="row g-2">
    <div class="col-md-6"><div class="card p-3 h-100">
        <b class="small mb-2">الدفع</b>
        @foreach ($inv->payments as $p)
            <div class="d-flex justify-content-between small"><span>{{ $p->methodLabel() }} @if ($p->method === 'cash' && $p->account)<span class="text-muted">— {{ $p->account->name }}</span>@endif @if ($p->machineBranch)<span class="badge text-bg-warning fw-normal">ماكينة {{ $p->machineBranch->name }}</span>@endif @if ($p->reference)<div class="text-muted">{{ $p->referenceText() }}</div>@endif @if ($p->fxText())<div class="text-muted num">{{ $p->fxText() }}</div>@endif</span><span class="num">{{ money($p->amount, $inv->currency_code) }}</span></div>
        @endforeach
    </div></div>
    <div class="col-md-6"><div class="card p-3">
        <div class="d-flex justify-content-between"><span>الإجمالي</span><b class="num">{{ money($inv->subtotal, $inv->currency_code) }}</b></div>
        @if ((float) $inv->discount)<div class="d-flex justify-content-between text-danger"><span>الخصم</span><b class="num">− {{ money($inv->discount, $inv->currency_code) }}</b></div>@endif
        <hr class="my-2">
        <div class="d-flex justify-content-between fs-5"><span>الصافي</span><b class="num">{{ money($inv->total, $inv->currency_code) }}</b></div>
        @if ($usd)<div class="d-flex justify-content-between small text-muted"><span>بالدينار</span><span class="num">{{ money($inv->total_base) }}</span></div>@endif
    </div></div>
</div>

@if ($inv->returns->isNotEmpty())
<div class="card mt-3"><div class="card-header bg-white fw-bold"><i class="bi bi-arrow-return-right"></i> المرتجعات على هذه الفاتورة</div>
<div class="list-group list-group-flush">
    @foreach ($inv->returns as $r)
        <a href="{{ route('sales-returns.show', $r) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
            <span><span class="num">{{ $r->number }}</span> <span class="small text-muted">{{ $r->return_date->format('Y-m-d') }} · {{ $r->lines->sum('qty') }} قطعة · {{ $r->refundLabel() }}</span></span>
            <span class="num text-danger">{{ money($r->total, $r->currency_code) }}</span>
        </a>
    @endforeach
</div></div>
@endif
<p class="small text-muted mt-2 no-print">الفاتورة مرحّلة ولا تُعدّل. للتصحيح: مرتجع مبيعات.</p>
@endsection
