@extends('layouts.app')
@section('title', 'شركات التوصيل')
@section('content')
<x-page-header title="شركات التوصيل"><a href="{{ route('delivery.index') }}" class="btn btn-light"><i class="bi bi-truck"></i> الطلبات</a></x-page-header>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الشركة</th><th>الحساب</th><th class="num">عمولة افتراضية</th><th class="num">غير محصّل</th><th></th></tr></thead>
    @forelse ($companies as $c)
        <tr>
            <td class="fw-semibold">{{ $c->name }} @unless ($c->is_active)<span class="badge text-bg-secondary">موقوفة</span>@endunless<div class="small text-muted num">{{ $c->phone }}</div></td>
            <td class="small">@can('reports.ledger')<a href="{{ route('reports.ledger', ['account_id' => $c->account_id]) }}">{{ $c->account->code }}</a>@else<span class="num">{{ $c->account->code }}</span>@endcan</td>
            <td class="num">{{ amount($c->default_fee) }}</td>
            <td class="num">{{ $open[$c->id]->n ?? 0 }} طلبية · {{ amount($open[$c->id]->amount ?? 0) }}</td>
            <td><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#edit{{ $c->id }}"><i class="bi bi-pencil"></i></button></td>
        </tr>
        <tr class="collapse" id="edit{{ $c->id }}"><td colspan="5">
            <form method="POST" action="{{ route('delivery-companies.update', $c) }}" class="row g-2">@csrf @method('PUT')
                <div class="col-6 col-md-3"><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required></div>
                <div class="col-6 col-md-2"><input class="form-control form-control-sm num" name="phone" value="{{ $c->phone }}" placeholder="الهاتف"></div>
                <div class="col-6 col-md-2"><input class="form-control form-control-sm num" name="default_fee" value="{{ (float) $c->default_fee }}" placeholder="العمولة"></div>
                <div class="col-6 col-md-2"><div class="form-check mt-1"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($c->is_active) id="a{{ $c->id }}"><label class="form-check-label small" for="a{{ $c->id }}">نشطة</label></div></div>
                <div class="col-12 col-md-3"><button class="btn btn-sm btn-brand w-100">حفظ</button></div>
            </form></td></tr>
    @empty<tr><td colspan="5" class="text-center text-muted py-4">لا توجد شركات بعد</td></tr>@endforelse
</table></div></div></div>
<div class="col-lg-4"><div class="card p-3">
    <div class="fw-semibold mb-2"><i class="bi bi-plus-circle"></i> شركة توصيل جديدة</div>
    <form method="POST" action="{{ route('delivery-companies.store') }}">@csrf
        <input class="form-control mb-2" name="name" placeholder="اسم الشركة" required>
        <input class="form-control mb-2 num" name="phone" placeholder="الهاتف">
        <label class="form-label small">عمولة التوصيل الافتراضية للطلبية (د.ل)</label>
        <input class="form-control mb-2 num" name="default_fee" value="0" inputmode="decimal">
        <button class="btn btn-brand w-100">إضافة</button>
    </form>
    <div class="small text-muted mt-2">يُفتح للشركة حساب تحت «ذمم شركات التوصيل»: تُقيَّد عليه فواتير التوصيل، ويُخصم منه عند التحصيل أو الإرجاع.</div>
</div></div>
</div>
@endsection
