@extends('layouts.app')
@section('title', 'طلبات الشراء')
@section('content')
<x-page-header title="طلبات الشراء">
    <a href="{{ route('shortages.index') }}" class="btn btn-light"><i class="bi bi-exclamation-triangle"></i> النواقص</a>
    <a href="{{ route('purchase-requests.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> طلب جديد</a>
</x-page-header>
<div class="d-flex flex-wrap gap-2 mb-2 no-print">
    <a href="{{ route('purchase-requests.index') }}" class="btn btn-sm btn-outline-dark {{ request('status') ? '' : 'active' }}">الكل</a>
    @foreach (\App\Models\PurchaseRequest::STATUSES as $k => [$l, $c])
        <a href="{{ route('purchase-requests.index', ['status' => $k]) }}" class="btn btn-sm btn-outline-{{ $c === 'light' ? 'secondary' : $c }} {{ request('status') === $k ? 'active' : '' }}">{{ $l }}</a>
    @endforeach
</div>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th class="num">الأصناف</th><th class="num">الإجمالي التقديري</th><th>الحالة</th><th class="d-none d-md-table-cell">بواسطة</th></tr></thead>
    <tbody>
    @forelse ($reqs as $r)
        <tr onclick="location='{{ route('purchase-requests.show', $r) }}'" style="cursor:pointer">
            <td><a href="{{ route('purchase-requests.show', $r) }}" class="num">{{ $r->number }}</a></td>
            <td class="num">{{ $r->request_date->format('Y-m-d') }}</td>
            <td>{{ $r->supplier?->name ?? '—' }}</td>
            <td class="num">{{ $r->lines_count }}</td>
            <td class="num">{{ amount($r->total) }}</td>
            <td><span class="badge text-bg-{{ $r->statusColor() }}">{{ $r->statusLabel() }}</span></td>
            <td class="d-none d-md-table-cell small">{{ $r->creator?->name }}</td>
        </tr>
    @empty<tr><td colspan="7" class="text-center text-muted py-4">لا توجد طلبات شراء</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $reqs->links() }}</div>
@endsection
