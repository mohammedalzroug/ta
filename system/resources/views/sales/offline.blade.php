@extends('layouts.app')
@section('title', 'مبيعات دون إنترنت للمراجعة')
@section('content')
<x-page-header title="مبيعات دون إنترنت تعذر ترحيلها" />
<div class="alert alert-light border small"><i class="bi bi-wifi-off"></i> فواتير بيعت أثناء انقطاع الإنترنت ثم تعذر ترحيلها عند المزامنة (مثلاً الرصيد نفد، أو التاريخ مقفل، أو الوردية). عالج السبب ثم «أعد المحاولة»، أو استبعدها إذا سُجلت يدوياً.</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>البائع</th><th>التاريخ</th><th>الأصناف</th><th>السبب</th><th></th></tr></thead>
    <tbody>
    @forelse ($failures as $f)
        @php $items = \App\Models\Item::whereIn('id', collect($f->payload['lines'] ?? [])->pluck('item_id'))->pluck('name', 'id'); @endphp
        <tr><td>{{ $f->user->name }}</td><td class="num small">{{ $f->payload['invoice_date'] ?? '' }}<div class="text-muted">{{ $f->created_at->format('Y-m-d H:i') }}</div></td>
            <td class="small">@foreach ($f->payload['lines'] ?? [] as $l)<div>{{ $items[$l['item_id'] ?? 0] ?? '؟' }} × <span class="num">{{ $l['qty'] ?? '' }}</span> @ <span class="num">{{ $l['unit_price'] ?? '' }}</span></div>@endforeach
                @foreach ($f->payload['services'] ?? [] as $s)<div>خدمة: {{ $s['description'] ?? '' }} <span class="num">{{ $s['amount'] ?? '' }}</span></div>@endforeach</td>
            <td class="small text-danger">{{ $f->error }}</td>
            <td class="text-nowrap">
                <form method="POST" action="{{ route('offline.retry', $f) }}" class="d-inline">@csrf<button class="btn btn-sm btn-brand">أعد المحاولة</button></form>
                <form method="POST" action="{{ route('offline.dismiss', $f) }}" class="d-inline" onsubmit="return confirm('استبعاد الفاتورة؟')">@csrf<button class="btn btn-sm btn-outline-secondary">استبعاد</button></form></td></tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا توجد فواتير معلقة. كل المبيعات دون اتصال رُحّلت.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $failures->links() }}</div>
@endsection
