@extends('layouts.app')
@section('title', 'مطابقة المصرف')
@section('content')
<x-page-header title="مطابقة كشف المصرف" />
<div class="row g-3">
<div class="col-12 col-lg-4">
    <div class="card p-3">
        <div class="fw-bold mb-2">مطابقة جديدة</div>
        <form method="POST" action="{{ route('bank-recs.store') }}" class="row g-2">@csrf
            <div class="col-12"><label class="form-label">حساب المصرف</label><select class="form-select" name="account_id" required>@foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label">تاريخ الكشف</label><input type="date" class="form-control" name="statement_date" value="{{ old('statement_date', now()->toDateString()) }}" required></div>
            <div class="col-6"><label class="form-label">رصيد الكشف</label><input class="form-control num" name="statement_balance" value="{{ old('statement_balance') }}" inputmode="decimal" required></div>
            <div class="col-12"><button class="btn btn-brand w-100">بدء المطابقة</button></div>
        </form>
        <div class="form-text mt-2">علّم الحركات الظاهرة في كشف المصرف. عمولات المصرف والفوائد والإيداعات المباشرة تُسجل أولاً بقيد يدوي أو سند، ثم تُعلّم.</div>
    </div>
</div>
<div class="col-12 col-lg-8">
    <div class="card"><div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>المصرف</th><th>تاريخ الكشف</th><th class="num">رصيد الكشف</th><th class="num">الرصيد الدفتري</th><th>الحالة</th><th></th></tr></thead>
        <tbody>
        @forelse ($recs as $r)
            <tr><td>{{ $r->account->name }}</td><td class="num">{{ $r->statement_date->format('Y-m-d') }}</td><td class="num">{{ amount($r->statement_balance) }}</td>
                <td class="num">{{ $r->status === 'done' ? amount($r->book_balance) : '—' }}</td>
                <td>{!! $r->status === 'done' ? '<span class="badge text-bg-success">مكتملة</span>' : '<span class="badge text-bg-warning">مفتوحة</span>' !!}</td>
                <td><a href="{{ route('bank-recs.show', $r) }}" class="btn btn-sm btn-outline-secondary">فتح</a></td></tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-4">لا توجد مطابقات.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="mt-2">{{ $recs->links() }}</div>
</div>
</div>
@endsection
