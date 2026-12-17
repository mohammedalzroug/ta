@extends('layouts.app')
@section('title', 'تقرير المبيعات والأرباح')
@section('content')
@php
    $f = fn ($m) => amount(\App\Support\Money::fromMinor($m));
    $showCost = auth()->user()->can('inventory.costs');
@endphp
<x-page-header title="تقرير المبيعات والأرباح"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-2 no-print"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="small text-muted">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $from }}"></div>
    <div class="col-6 col-md-2"><label class="small text-muted">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}"></div>
    @if ($branches->count() > 1)<div class="col-6 col-md-2"><label class="small text-muted">الفرع</label><select class="form-select form-select-sm" name="branch_id"><option value="">الكل</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
    <div class="col-6 col-md-2"><label class="small text-muted">النوع</label><select class="form-select form-select-sm" name="kind"><option value="">الكل</option>@foreach (\App\Models\SalesInvoice::KINDS as $k => [$l])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-8 col-md-2"><label class="small text-muted">البائع</label><select class="form-select form-select-sm" name="seller_id"><option value="">الكل</option>@foreach ($sellers as $s)<option value="{{ $s->id }}" @selected(request('seller_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-4 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>

<div class="row g-2 mb-3">
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">الفواتير</div><div class="value num">{{ $summary['count'] }}</div></div></div>
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">المبيعات</div><div class="value num">{{ $f($summary['sales']) }}</div></div></div>
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">المرتجعات</div><div class="value num text-danger">{{ $f($summary['returns']) }}</div></div></div>
    <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">صافي المبيعات</div><div class="value num">{{ $f($summary['net']) }}</div></div></div>
    @if ($showCost)
        <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">تكلفة المبيعات</div><div class="value num">{{ $f($summary['cost']) }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card p-2 h-100 stat-card"><div class="small text-muted">مجمل الربح</div><div class="value num {{ $summary['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $f($summary['profit']) }}</div>
            @if ($summary['net'] > 0)<div class="small text-muted num">{{ number_format($summary['profit'] * 100 / $summary['net'], 1) }}%</div>@endif</div></div>
    @endif
</div>
<div class="small text-muted mb-2">بالدينار. فواتير الدولار بما يقابلها بسعر صرف الفاتورة. الخصم الممنوح في الفترة: <span class="num">{{ $f($summary['discount']) }}</span>.</div>

<div class="row g-2 mb-3">
    <div class="col-md-6"><div class="card h-100"><div class="card-header bg-white fw-bold">حسب البائع</div>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>البائع</th><th class="num">فواتير</th><th class="num">المبيعات</th>@if ($showCost)<th class="num">الربح</th>@endif</tr></thead><tbody>
        @forelse ($bySeller as $r)<tr><td>{{ $r['name'] }}</td><td class="num">{{ $r['count'] }}</td><td class="num">{{ $f($r['total']) }}</td>@if ($showCost)<td class="num">{{ $f($r['profit']) }}</td>@endif</tr>
        @empty<tr><td colspan="4" class="text-muted text-center">—</td></tr>@endforelse
        </tbody></table></div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-header bg-white fw-bold">حسب طريقة الدفع</div>
        <div class="table-responsive"><table class="table table-sm mb-0"><tbody>
        @forelse ($byMethod as $m => $v)<tr><td>{{ \App\Models\SalesInvoice::METHODS[$m] ?? $m }}</td><td class="num">{{ $f($v) }}</td></tr>
        @empty<tr><td class="text-muted text-center">—</td></tr>@endforelse
        </tbody></table></div></div></div>
</div>

<div class="card mb-3"><div class="card-header bg-white fw-bold">الأصناف الأكثر مبيعاً</div>
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle"><thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">المبيعات</th>@if ($showCost)<th class="num">الربح</th>@endif</tr></thead><tbody>
    @forelse ($byItem as $r)<tr><td><a href="{{ route('items.show', $r['item']) }}" data-item-quick="{{ $r['item']->id }}">{{ $r['item']->name }}</a></td><td class="num">{{ $r['qty'] }}</td><td class="num">{{ $f($r['total']) }}</td>@if ($showCost)<td class="num">{{ $f($r['profit']) }}</td>@endif</tr>
    @empty<tr><td colspan="4" class="text-muted text-center py-3">لا توجد مبيعات في الفترة</td></tr>@endforelse
    </tbody></table></div></div>

<div class="card mb-3"><div class="card-header bg-white fw-bold">الفواتير @if ($invoices->hasPages())<span class="small text-muted fw-normal">(<span class="num">{{ $invoices->firstItem() }}–{{ $invoices->lastItem() }}</span> من <span class="num">{{ number_format($invoices->total()) }}</span>)</span>@endif</div><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>الرقم</th><th class="d-none d-md-table-cell">التاريخ</th><th>الزبون</th><th class="d-none d-md-table-cell">الدفع</th><th class="num">القيمة د.ل</th>@if ($showCost)<th class="num d-none d-md-table-cell">الربح</th>@endif</tr></thead>
    <tbody>
    @foreach ($invoices as $i)
        <tr><td class="num"><a href="{{ route('sales.show', $i) }}">{{ $i->number }}</a><div class="small text-muted d-md-none">{{ $i->invoice_date->format('Y-m-d') }}</div></td>
            <td class="num d-none d-md-table-cell">{{ $i->invoice_date->format('Y-m-d') }}</td><td class="small">{{ $i->partyName() }}</td>
            <td class="small d-none d-md-table-cell">{{ $i->paymentSummary() }}</td><td class="num">{{ amount($i->total_base) }}</td>
            @if ($showCost)<td class="num d-none d-md-table-cell">{{ $f(\App\Support\Money::toMinor($i->total_base) - \App\Support\Money::toMinor($i->cost_total)) }}</td>@endif</tr>
    @endforeach
    </tbody>
</table></div></div>
@if ($invoices->hasPages())<div class="mb-3 no-print">{{ $invoices->links() }}</div>@endif
@if ($returns->isNotEmpty())
<div class="card"><div class="card-header bg-white fw-bold">المرتجعات</div><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>الزبون</th><th class="d-none d-md-table-cell">الفاتورة</th><th class="num">القيمة د.ل</th></tr></thead>
    <tbody>
    @foreach ($returns as $r)
        <tr><td class="num"><a href="{{ route('sales-returns.show', $r) }}">{{ $r->number }}</a></td><td class="num">{{ $r->return_date->format('Y-m-d') }}</td><td class="small">{{ $r->partyName() }}</td>
            <td class="num small d-none d-md-table-cell">{{ $r->invoice?->number ?? 'حر' }}</td><td class="num text-danger">{{ amount($r->total_base) }}</td></tr>
    @endforeach
    </tbody>
</table></div></div>
@endif
@endsection
