@extends('layouts.app')
@section('title', 'القبض من العملاء')
@section('content')
<x-page-header title="القبض من العملاء">
    @can('customer_receipts.create')<a href="{{ route('customer-receipts.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> قبض جديد</a>@endcan
</x-page-header>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>العميل</th><th class="d-none d-md-table-cell">إلى</th><th class="num">المبلغ</th></tr></thead>
    <tbody>
    @forelse ($receipts as $r)
        <tr onclick="location='{{ route('customer-receipts.show', $r) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('customer-receipts.show', $r) }}">{{ $r->number }}</a></td>
            <td class="num">{{ $r->receipt_date->format('Y-m-d') }}</td>
            <td class="small">{{ $r->customer->name }}</td>
            <td class="small d-none d-md-table-cell">{{ $r->account->name }}</td>
            <td class="num">{{ money($r->amount, $r->currency_code) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا توجد سندات قبض</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $receipts->links() }}</div>
@endsection
