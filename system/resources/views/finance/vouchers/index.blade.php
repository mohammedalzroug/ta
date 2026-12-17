@extends('layouts.app')
@section('title', 'السندات')
@section('content')
<x-page-header title="سندات الصرف والقبض والتحويل">
    @foreach (\App\Models\Voucher::TYPES as $t => [$l, $p, $perm])@can($perm)<a href="{{ route('vouchers.create', $t) }}" class="btn btn-sm {{ $t === 'payment' ? 'btn-brand' : 'btn-outline-secondary' }}"><i class="bi bi-plus-lg"></i> {{ $l }}</a>@endcan @endforeach
</x-page-header>
<form class="card p-2 mb-2"><div class="row g-2">
    <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="type"><option value="">كل الأنواع</option>@foreach (\App\Models\Voucher::TYPES as $t => [$l])<option value="{{ $t }}" @selected(request('type') === $t)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="from" value="{{ request('from') }}"></div>
    <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="to" value="{{ request('to') }}"></div>
    <div class="col-4 col-md-3"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="رقم، مستفيد، بيان"></div>
    <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>السند</th><th>التاريخ</th><th>الحساب</th><th class="d-none d-md-table-cell">الصندوق</th><th class="num">المبلغ</th></tr></thead>
    <tbody>
    @forelse ($vouchers as $v)
        <tr onclick="location='{{ route('vouchers.show', $v) }}'" style="cursor:pointer">
            <td><a href="{{ route('vouchers.show', $v) }}" class="num">{{ $v->number }}</a> <span class="badge text-bg-light border">{{ $v->typeLabel() }}</span>@if ($v->party)<div class="small text-muted">{{ $v->party }}</div>@endif</td>
            <td class="num small">{{ $v->voucher_date->format('Y-m-d') }}</td>
            <td>{{ in_array($v->type, ['advance', 'salary'], true) ? $v->employee?->name : $v->counterAccount->name }}@if ($v->notes)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($v->notes, 50) }}</div>@endif</td>
            <td class="d-none d-md-table-cell small">{{ $v->moneyAccount->name }}</td>
            <td class="num fw-semibold {{ $v->type === 'receipt' ? 'text-success' : '' }}">{{ money($v->amount, $v->currency_code) }}</td>
        </tr>
    @empty<tr><td colspan="5" class="text-center text-muted py-4">لا توجد سندات</td></tr>@endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $vouchers->links() }}</div>
@endsection
