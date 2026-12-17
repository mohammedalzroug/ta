@extends('layouts.app')
@section('title', 'مرتجعات المبيعات')
@section('content')
<x-page-header title="مرتجعات المبيعات">
    @can('sales.return')<a href="{{ route('sales-returns.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> مرتجع جديد</a>@endcan
</x-page-header>
<form class="d-flex flex-wrap gap-2 mb-2"><input class="form-control form-control-sm" style="max-width:220px" name="q" value="{{ request('q') }}" placeholder="رقم المرتجع"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button></form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>الزبون</th><th class="d-none d-md-table-cell">الفاتورة</th><th class="d-none d-md-table-cell">الرد</th><th class="num">القيمة</th></tr></thead>
    <tbody>
    @forelse ($returns as $r)
        <tr onclick="location='{{ route('sales-returns.show', $r) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('sales-returns.show', $r) }}">{{ $r->number }}</a></td>
            <td class="num">{{ $r->return_date->format('Y-m-d') }}</td>
            <td class="small">{{ $r->partyName() }}</td>
            <td class="num small d-none d-md-table-cell">{{ $r->invoice?->number ?? 'حر' }}</td>
            <td class="small d-none d-md-table-cell">{{ $r->refundLabel() }}</td>
            <td class="num">{{ money($r->total, $r->currency_code) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد مرتجعات.</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $returns->links() }}</div>
@endsection
