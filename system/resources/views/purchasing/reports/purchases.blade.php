@extends('layouts.app')
@section('title', 'تقرير المشتريات')
@section('content')
<x-page-header title="تقرير المشتريات"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-2 no-print"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="small text-muted">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $from }}"></div>
    <div class="col-6 col-md-2"><label class="small text-muted">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}"></div>
    <div class="col-6 col-md-2"><label class="small text-muted">النوع</label><select class="form-select form-select-sm" name="kind"><option value="">الكل</option>@foreach (\App\Models\PurchaseInvoice::KINDS as $k => [$l])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="small text-muted">المورد</label><select class="form-select form-select-sm" name="supplier_id"><option value="">الكل</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-12 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="card mb-3">
    <div class="card-header bg-white fw-bold">حسب المورد</div>
    <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>المورد</th><th class="num">عدد الفواتير</th><th class="num">قيمة البضاعة د.ل</th><th class="num">تكاليف الشحن</th><th class="num">المردودات</th><th class="num d-none d-md-table-cell">بالدولار</th></tr></thead>
        <tbody>
        @forelse ($bySupplier as $name => $r)
            <tr><td>{{ $name }}</td><td class="num">{{ $r['count'] }}</td><td class="num">{{ amount($r['subtotal_base']) }}</td><td class="num">{{ amount($r['costs_base'], 3, true) }}</td><td class="num text-danger">{{ amount($r['returns'], 3, true) }}</td><td class="num d-none d-md-table-cell">{{ amount($r['usd'], 2, true) }}</td></tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-3">لا توجد مشتريات في الفترة</td></tr>
        @endforelse
        @if ($bySupplier->isNotEmpty())
            <tr class="row-total"><td>المجموع</td><td class="num">{{ $invoices->count() }}</td>
                <td class="num">{{ amount(\App\Support\Money::fromMinor($invoices->sum(fn ($i) => \App\Support\Money::toMinor($i->subtotal_base)))) }}</td>
                <td class="num">{{ amount(\App\Support\Money::fromMinor($invoices->sum(fn ($i) => \App\Support\Money::toMinor($i->costs_base)))) }}</td>
                <td class="num text-danger">{{ amount(\App\Support\Money::fromMinor($returns->sum(fn ($r) => \App\Support\Money::toMinor($r->total_base))), 3, true) }}</td><td class="d-none d-md-table-cell"></td></tr>
        @endif
        </tbody>
    </table></div>
</div>
<div class="card"><div class="card-header bg-white fw-bold">الفواتير</div><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th class="d-none d-md-table-cell">الفرع</th><th>الحالة</th><th class="num">القيمة د.ل</th></tr></thead>
    <tbody>
    @foreach ($invoices as $i)
        <tr><td class="num"><a href="{{ route('purchases.show', $i) }}">{{ $i->number }}</a></td><td class="num">{{ $i->invoice_date->format('Y-m-d') }}</td><td class="small">{{ $i->partyName() }}</td>
            <td class="small d-none d-md-table-cell">{{ $i->branch->name }}</td><td class="small">{{ $i->statusLabel() }}</td><td class="num">{{ amount($i->subtotal_base) }}</td></tr>
    @endforeach
    </tbody>
</table></div></div>
@if ($returns->isNotEmpty())
<div class="card mt-3"><div class="card-header bg-white fw-bold">مردودات المشتريات</div><div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th class="d-none d-md-table-cell">الفاتورة</th><th class="num">القيمة د.ل</th></tr></thead>
    <tbody>
    @foreach ($returns as $r)
        <tr><td class="num"><a href="{{ route('purchase-returns.show', $r) }}">{{ $r->number }}</a></td><td class="num">{{ $r->return_date->format('Y-m-d') }}</td><td class="small">{{ $r->partyName() }}</td>
            <td class="num small d-none d-md-table-cell">{{ $r->invoice?->number ?? 'حر' }}</td><td class="num">{{ amount($r->total_base) }}</td></tr>
    @endforeach
    </tbody>
</table></div></div>
@endif
<p class="small text-muted mt-2">فواتير الاستيراد الملغاة لا تدخل في التقرير.</p>
@endsection
