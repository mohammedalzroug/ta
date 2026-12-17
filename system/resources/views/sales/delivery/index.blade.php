@extends('layouts.app')
@section('title', 'طلبات التوصيل')
@section('content')
<x-page-header title="طلبات التوصيل">
    <a href="{{ route('delivery-companies.index') }}" class="btn btn-light"><i class="bi bi-building"></i> شركات التوصيل</a>
    @can('delivery.settle')<a href="{{ route('delivery.collect') }}" class="btn btn-brand"><i class="bi bi-cash-stack"></i> تحصيل من شركة</a>@endcan
</x-page-header>
@if ($companies->isEmpty())
<div class="alert alert-info">أضف شركة التوصيل أولاً من «شركات التوصيل». بعدها اختر طريقة الدفع «توصيل» في نقطة البيع أو فاتورة الجملة.</div>
@endif
<form class="card p-2 mb-2"><div class="row g-2">
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="status">
        @foreach (['open' => 'غير محصّلة (قيد التوصيل + وصلت)', 'pending' => 'قيد التوصيل', 'delivered' => 'وصلت — بانتظار التحصيل', 'settled' => 'تم التحصيل', 'returned' => 'مرتجعة', 'all' => 'الكل'] as $k => $v)
            <option value="{{ $k }}" @selected(request('status', 'open') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="company"><option value="">كل الشركات</option>
        @foreach ($companies as $c)<option value="{{ $c->id }}" @selected(request('company') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-8 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="الفاتورة، المستلم، الهاتف، رقم الشحنة"></div>
    <div class="col-4 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</div></form>
<div class="small text-muted mb-2">العدد <b class="num">{{ $totals->n }}</b> — القيمة <b class="num">{{ money($totals->amount) }}</b></div>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>الفاتورة</th><th>المستلم</th><th>الشركة</th><th class="num">القيمة</th><th class="num d-none d-md-table-cell">العمولة</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @forelse ($orders as $o)
        <tr>
            <td><a href="{{ route('sales.show', $o->invoice) }}" class="num">{{ $o->invoice->number }}</a><div class="small text-muted num">{{ $o->invoice->invoice_date->format('Y-m-d') }}</div></td>
            <td>{{ $o->recipient_name }}<div class="small text-muted"><span class="num">{{ $o->recipient_phone }}</span> {{ $o->address }}@if ($o->tracking) · شحنة <span class="num">{{ $o->tracking }}</span>@endif</div></td>
            <td class="small">{{ $o->company->name }}</td>
            <td class="num fw-semibold">{{ amount($o->amount) }}</td>
            <td class="num d-none d-md-table-cell">{{ amount($o->fee) }}</td>
            <td><span class="badge text-bg-{{ $o->statusColor() }}">{{ $o->statusLabel() }}</span>
                @if ($o->settlement)<div class="small"><a href="{{ route('delivery.settlements.show', $o->settlement) }}" class="num">{{ $o->settlement->number }}</a></div>@endif
                @if ($o->salesReturn)<div class="small num">{{ $o->salesReturn->number }}</div>@endif</td>
            <td class="text-nowrap">
                @if ($o->status === 'pending')
                    <form method="POST" action="{{ route('delivery.delivered', $o) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success py-0" title="وصلت للزبون"><i class="bi bi-check2"></i> وصلت</button></form>
                @endif
                @if ($o->isOpen())@can('delivery.settle')
                    <form method="POST" action="{{ route('delivery.return', $o) }}" class="d-inline" onsubmit="return confirm('الطلبية لم تُسلَّم ورجعت البضاعة؟ سيُرحَّل مرتجع كامل للفاتورة.')">@csrf<button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-arrow-return-left"></i> رجعت</button></form>
                @endcan @endif
            </td>
        </tr>
    @empty<tr><td colspan="7" class="text-center text-muted py-4">لا توجد طلبيات</td></tr>@endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $orders->links() }}</div>
@endsection
