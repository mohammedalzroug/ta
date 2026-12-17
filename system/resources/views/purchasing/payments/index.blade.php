@extends('layouts.app')
@section('title', 'سداد الموردين')
@section('content')
<x-page-header title="سداد الموردين">
    @can('supplier_payments.create')<a href="{{ route('supplier-payments.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> سداد جديد</a>@endcan
</x-page-header>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th class="d-none d-md-table-cell">من</th><th class="num">المبلغ</th></tr></thead>
    <tbody>
    @forelse ($payments as $p)
        <tr onclick="location='{{ route('supplier-payments.show', $p) }}'" style="cursor:pointer">
            <td class="num"><a href="{{ route('supplier-payments.show', $p) }}">{{ $p->number }}</a></td>
            <td class="num">{{ $p->payment_date->format('Y-m-d') }}</td>
            <td class="small">{{ $p->supplier->name }}</td>
            <td class="small d-none d-md-table-cell">{{ $p->payAccount->name }}</td>
            <td class="num">{{ money($p->amount, $p->currency_code) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-muted py-4">لا توجد سندات سداد</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $payments->links() }}</div>
@endsection
