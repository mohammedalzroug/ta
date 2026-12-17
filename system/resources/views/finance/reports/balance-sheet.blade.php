@extends('layouts.app')
@section('title', 'الميزانية العمومية')
@section('content')
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); $from = null; @endphp
<x-page-header title="الميزانية العمومية (المركز المالي)"><button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></x-page-header>
<form class="card p-2 mb-3 no-print"><div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label">في تاريخ</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}"></div>
    <div class="col-6 col-md-2"><label class="form-label">الفرع</label><select class="form-select form-select-sm" name="branch_id">@if (auth()->user()->canAccessAllBranches())<option value="">كل الفروع</option>@endif @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</div></form>
@unless ($r['balanced'])<div class="alert alert-warning small">الميزانية غير متوازنة {{ $branchId ? '— طبيعي عند اختيار فرع واحد إذا كانت هناك قيود بين الفروع (مثل رأس المال أو التحويلات).' : '— راجع ميزان المراجعة.' }}</div>@endunless
<div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header bg-white fw-bold">الأصول</div>
        <table class="table table-sm mb-0">@foreach ($r['assets'] as $sec)@include('finance.reports._section', ['sec' => $sec])@endforeach
            <tr class="row-total"><td>مجموع الأصول</td><td class="num text-end">{{ $m($r['total_assets']) }}</td></tr></table></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header bg-white fw-bold">الالتزامات وحقوق الملكية</div>
        <table class="table table-sm mb-0">
            @foreach ($r['liabilities'] as $sec)@include('finance.reports._section', ['sec' => $sec])@endforeach
            <tr class="fw-semibold"><td>مجموع الالتزامات</td><td class="num text-end">{{ $m($r['total_liabilities']) }}</td></tr>
            <tr class="table-light"><td colspan="2" class="fw-semibold">حقوق الملكية</td></tr>
            @foreach ($r['equity'] as $sec)@foreach ($sec['rows'] as $row)<tr><td class="ps-4">{{ $row['account']->name }}</td><td class="num text-end">{{ $m($row['amount']) }}</td></tr>@endforeach @endforeach
            <tr><td class="ps-4">{{ $r['profit'] >= 0 ? 'صافي ربح' : 'صافي خسارة' }} غير مُقفل</td><td class="num text-end {{ $r['profit'] < 0 ? 'text-danger' : '' }}">{{ $m($r['profit']) }}</td></tr>
            <tr class="fw-semibold"><td>مجموع حقوق الملكية</td><td class="num text-end">{{ $m($r['total_equity']) }}</td></tr>
            <tr class="row-total"><td>مجموع الالتزامات وحقوق الملكية</td><td class="num text-end">{{ $m($r['total_liabilities'] + $r['total_equity']) }}</td></tr>
        </table></div></div>
</div>
@endsection
