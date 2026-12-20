@extends('layouts.app')
@section('title', 'طلب الشراء '.$pr->number)
@section('content')
<x-page-header :title="'طلب الشراء '.$pr->number">
    <button type="button" class="btn btn-light" onclick="window.print()"><i class="bi bi-printer"></i> طباعة</button>
    @if ($pr->isOpen())<a href="{{ route('purchase-requests.edit', $pr) }}" class="btn btn-light"><i class="bi bi-pencil"></i> تعديل</a>@endif
</x-page-header>
<div class="d-none d-print-block text-center mb-2"><h4 class="mb-0">{{ company_name() }}</h4><div>طلب شراء <span class="num">{{ $pr->number }}</span></div></div>
<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-6 col-md-3"><span class="text-muted">التاريخ:</span> <b class="num">{{ $pr->request_date->format('Y-m-d') }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">المورد:</span> <b>{{ $pr->supplier?->name ?? '—' }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">الحالة:</span> <span class="badge text-bg-{{ $pr->statusColor() }}">{{ $pr->statusLabel() }}</span>
        @if ($pr->invoice) — <a href="{{ route('purchases.show', $pr->invoice) }}" class="num">{{ $pr->invoice->number }}</a>@endif</div>
    <div class="col-6 col-md-3"><span class="text-muted">بواسطة:</span> {{ $pr->creator?->name }} @if ($pr->branch)<span class="text-muted">— {{ $pr->branch->name }}</span>@endif</div>
    @if ($pr->notes)<div class="col-12"><span class="text-muted">ملاحظات:</span> {{ $pr->notes }}</div>@endif
</div></div>
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>#</th><th>الصنف</th><th class="num">الرصيد وقت الطلب</th><th class="num">الكمية</th>@if ($showCost)<th class="num">سعر الشراء</th>@endif<th class="num">سعر البيع</th>@if ($showCost)<th class="num">الإجمالي</th>@endif<th>ملاحظة</th></tr></thead>
    <tbody>
    @foreach ($pr->lines as $k => $l)
        <tr>
            <td class="num">{{ $k + 1 }}</td>
            <td>@if ($l->item)<span data-item-quick="{{ $l->item_id }}" role="button">{{ $l->name }}</span>@else{{ $l->name }}@endif @if ($l->item)<div class="small text-muted num">{{ $l->item->code }}</div>@else <span class="badge text-bg-warning">صنف جديد</span>@endif</td>
            <td class="num">{{ $l->current_qty ?? '—' }}</td>
            <td class="num fw-semibold">{{ $l->qty }}</td>
            @if ($showCost)<td class="num">{{ $l->unit_cost !== null ? amount($l->unit_cost) : '—' }}</td>@endif
            <td class="num">{{ $l->sale_price !== null ? amount($l->sale_price) : '—' }}</td>
            @if ($showCost)<td class="num">{{ amount($l->line_total) }}</td>@endif
            <td class="small">{{ $l->note }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr class="fw-semibold"><td colspan="3">الإجمالي</td><td class="num">{{ $pr->lines->sum('qty') }}</td>@if ($showCost)<td></td>@endif<td></td>@if ($showCost)<td class="num">{{ amount($pr->total) }}</td>@endif<td></td></tr></tfoot>
</table></div></div>
@if ($pr->isOpen())
<div class="d-flex flex-wrap gap-2 no-print">
    @can('purchases.local')<a href="{{ route('purchases.create', ['kind' => 'local', 'copy' => 'request:'.$pr->id]) }}" class="btn btn-brand"><i class="bi bi-cart-plus"></i> تحويل إلى فاتورة شراء</a>@endcan
    @if ($pr->status === 'draft')
        <form method="POST" action="{{ route('purchase-requests.status', $pr) }}">@csrf<input type="hidden" name="status" value="sent"><button class="btn btn-outline-primary"><i class="bi bi-send"></i> أُرسل للمورد</button></form>
    @endif
    <form method="POST" action="{{ route('purchase-requests.status', $pr) }}">@csrf<input type="hidden" name="status" value="received"><button class="btn btn-outline-success"><i class="bi bi-check2-all"></i> تم الشراء</button></form>
    <form method="POST" action="{{ route('purchase-requests.status', $pr) }}" onsubmit="return confirm('إلغاء الطلب؟')">@csrf<input type="hidden" name="status" value="cancelled"><button class="btn btn-outline-danger"><i class="bi bi-x-circle"></i> إلغاء</button></form>
</div>
@if ($pr->lines->whereNull('item_id')->count())<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> عند التحويل لفاتورة شراء تُنسخ الأصناف المعرّفة تلقائياً، والأصناف الجديدة تُعرض لك لتعريفها بزر «صنف جديد» داخل الفاتورة.</div>@endif
@endif
@endsection
