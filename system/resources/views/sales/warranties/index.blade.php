@extends('layouts.app')
@section('title', 'قائمة الضمانات')
@section('content')
<x-page-header title="قائمة الضمانات"></x-page-header>
<div class="alert alert-info small py-2"><i class="bi bi-shield-check"></i> كل صنف عليه ضمان (من بطاقة الصنف) يُسجَّل هنا تلقائياً عند بيعه. عند رجوع الزبون ابحث بـ <b>IMEI</b> أو رقم الفاتورة أو هاتف الزبون لتعرف إن كان الضمان سارياً.</div>
@php $tabs = ['valid' => ['ساري', 'success'], 'soon' => ['ينتهي خلال 30 يوماً', 'warning'], 'expired' => ['منتهي', 'danger'], 'returned' => ['أُرجع', 'secondary'], 'all' => ['الكل', 'dark']]; @endphp
<div class="d-flex flex-wrap gap-2 mb-2 no-print">
    @foreach ($tabs as $k => [$label, $color])
        <a href="{{ route('warranties.index', ['status' => $k, 'q' => $q ?: null]) }}" class="btn btn-sm {{ $status === $k ? 'btn-'.$color : 'btn-outline-'.$color }}">{{ $label }}@isset($counts[$k]) <span class="badge text-bg-light">{{ $counts[$k] }}</span>@endisset</a>
    @endforeach
</div>
<form class="card p-2 mb-2 no-print">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="input-group">
        <input class="form-control form-control-lg num" name="q" value="{{ $q }}" placeholder="IMEI، رقم الفاتورة، اسم أو هاتف الزبون، اسم الصنف" autofocus>
        <button class="btn btn-brand px-4"><i class="bi bi-search"></i> تحقق</button>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>الصنف</th><th>IMEI</th><th>الزبون</th><th>الفاتورة</th><th>تاريخ البيع</th><th>المدة</th><th>ينتهي في</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse ($rows as $w)
        @php [$st, $color] = $w->state(); @endphp
        <tr>
            <td><span data-item-quick="{{ $w->item_id }}" role="button">{{ $w->item->name }}</span>@if ($w->qty > 1) <span class="badge text-bg-light border">× {{ $w->qty }}</span>@endif<div class="small text-muted num">{{ $w->item->code }} · {{ $w->branch->name }}</div></td>
            <td class="num small">{{ $w->imei ?? '—' }}</td>
            <td>{{ $w->partyName() }}@if ($w->partyPhone())<div class="small text-muted num">{{ $w->partyPhone() }}</div>@endif</td>
            <td class="num"><a href="{{ route('sales.show', $w->sales_invoice_id) }}">{{ $w->invoice->number }}</a></td>
            <td class="num">{{ $w->start_date->format('Y-m-d') }}</td>
            <td>{{ $w->period_label }}</td>
            <td class="num fw-semibold">{{ $w->end_date->format('Y-m-d') }}</td>
            <td><span class="badge text-bg-{{ $color }}">{{ $st }}</span>
                @if ($w->salesReturn)<div class="small"><a href="{{ route('sales-returns.show', $w->sales_return_id) }}" class="num">{{ $w->salesReturn->number }}</a></div>
                @elseif ($w->status === 'active')
                    @can('sales.return')<div class="no-print"><a class="small" href="{{ route('sales-returns.create', ['invoice' => $w->sales_invoice_id]) }}"><i class="bi bi-arrow-return-right"></i> مرتجع</a></div>@endcan
                @endif</td>
        </tr>
    @empty
        <tr><td colspan="8" class="text-center text-muted py-4">{{ $q ? 'لا يوجد ضمان مطابق لـ «'.$q.'»' : 'لا توجد ضمانات' }}</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $rows->links() }}</div>
@endsection
