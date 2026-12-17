@extends('layouts.app')
@section('title', 'كشوف المرتبات')
@section('content')
<x-page-header title="كشوف المرتبات">@can('reports.payroll')<a href="{{ route('reports.payroll') }}" class="btn btn-light"><i class="bi bi-calendar3"></i> تقرير سنوي</a>@endcan</x-page-header>
<div class="row g-3">
<div class="col-lg-4"><div class="card p-3">
    <div class="fw-semibold mb-2"><i class="bi bi-plus-circle"></i> إعداد كشف شهر</div>
    <form method="POST" action="{{ route('payroll.store') }}">@csrf
        <label class="form-label small">الشهر</label><input type="month" class="form-control mb-2" name="month" value="{{ old('month', now()->format('Y-m')) }}" required>
        <div class="small text-muted mb-1">نسبة الاستقطاع المبدئية من رصيد كل موظف (تُعدّل لكل موظف بعدها):</div>
        <div class="row g-2">
            <div class="col-4"><label class="form-label small">السلف %</label><input class="form-control form-control-sm num" name="advance_pct" value="{{ old('advance_pct', 100) }}"></div>
            <div class="col-4"><label class="form-label small">العجز %</label><input class="form-control form-control-sm num" name="shortage_pct" value="{{ old('shortage_pct', 100) }}"></div>
            <div class="col-4"><label class="form-label small">دين المشتريات %</label><input class="form-control form-control-sm num" name="customer_pct" value="{{ old('customer_pct', 0) }}"></div>
        </div>
        <button class="btn btn-brand w-100 mt-3"><i class="bi bi-calculator"></i> إعداد المسودة</button>
    </form>
    <div class="small text-muted mt-2">المسودة تجمع: الأساسي + المكافأة + عمولات البيع ونصيب الفنيين المستحقة في الشهر − الاستقطاعات.</div>
</div></div>
<div class="col-lg-8"><div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الشهر</th><th>الحالة</th><th class="num">الموظفون</th><th class="num">الإجمالي</th><th class="num">الاستقطاعات</th><th class="num">الصافي</th></tr></thead>
    <tbody>
    @forelse ($payrolls as $p)
        <tr onclick="location='{{ route('payroll.show', $p) }}'" style="cursor:pointer">
            <td><a href="{{ route('payroll.show', $p) }}" class="num fw-semibold">{{ $p->month }}</a> <span class="small text-muted num">{{ $p->number }}</span></td>
            <td><span class="badge {{ ['draft' => 'text-bg-warning', 'posted' => 'text-bg-info', 'paid' => 'text-bg-success'][$p->status] }}">{{ $p->statusLabel() }}</span></td>
            <td class="num">{{ $p->lines_count }}</td><td class="num">{{ amount($p->gross) }}</td><td class="num">{{ amount($p->deductions) }}</td><td class="num fw-semibold">{{ amount($p->net) }}</td>
        </tr>
    @empty<tr><td colspan="6" class="text-center text-muted py-4">لا توجد كشوف</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $payrolls->links() }}</div></div>
</div>
@endsection
