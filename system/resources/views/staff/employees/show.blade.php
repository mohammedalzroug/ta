@extends('layouts.app')
@section('title', $e->name)
@section('content')
<x-page-header :title="$e->name">
    @can('employees.manage')<a href="{{ route('employees.edit', $e) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> تعديل</a>@endcan
    @can('payroll.advances')@if (Route::has('vouchers.create'))<a href="{{ route('vouchers.create', ['type' => 'advance', 'employee_id' => $e->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-cash"></i> سلفة</a>@endif @endcan
    @can('payroll.pay')@if ((float) $balances['payable'] > 0)<a href="{{ route('vouchers.create', ['type' => 'salary', 'employee_id' => $e->id]) }}" class="btn btn-brand"><i class="bi bi-wallet"></i> صرف المرتب</a>@endif @endcan
</x-page-header>
<div class="row g-3 mb-3">
    @foreach ([['المستحق له', $balances['payable'], $e->payableAccount, 'bi-wallet2', 'green'], ['السلف', $balances['advances'], $e->advanceAccount, 'bi-cash', 'orange'], ['عجز الخزينة', $balances['shortages'], $e->shortageAccount, 'bi-exclamation-triangle', 'red'], ['دينه كعميل', $balances['customer'], $e->customer?->account, 'bi-person', 'blue']] as [$label, $val, $acc, $ic, $color])
        <div class="col-6 col-lg-3"><div class="card kpi p-3 h-100">
            <div class="d-flex align-items-center gap-2"><span class="kpi-ic {{ $color }}"><i class="bi {{ $ic }}"></i></span><span class="small text-muted">{{ $label }}</span></div>
            <div class="fs-5 fw-bold num mt-1">{{ money($val) }}</div>
            @if ($acc)@can('reports.ledger')<a class="small" href="{{ route('reports.ledger', ['account_id' => $acc->id]) }}">كشف الحساب</a>@endcan @endif
        </div></div>
    @endforeach
</div>
<div class="card p-3 mb-3"><div class="row g-2 small">
    <div class="col-6 col-md-3"><span class="text-muted">الرمز:</span> {{ $e->code }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الوظيفة:</span> {{ $e->job_title }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">الفرع:</span> {{ $e->branch?->name ?? 'كل الفروع' }}</div>
    <div class="col-6 col-md-3"><span class="text-muted">المرتب الأساسي:</span> <b class="num">{{ money($e->base_salary) }}</b></div>
    <div class="col-6 col-md-3"><span class="text-muted">الهاتف:</span> <span class="num">{{ $e->phone }}</span></div>
    <div class="col-6 col-md-3"><span class="text-muted">المستخدم:</span> {{ $e->user?->username ?? '—' }}</div>
    @if ($e->is_technician)<div class="col-6 col-md-3"><span class="text-muted">نسبة الفني:</span> <b class="num">{{ (float) $e->technician_rate }}%</b></div>@endif
    @if ($e->hired_at)<div class="col-6 col-md-3"><span class="text-muted">التعيين:</span> <span class="num">{{ $e->hired_at->format('Y-m-d') }}</span></div>@endif
</div></div>

<form class="card p-2 mb-2"><div class="row g-2 align-items-end">
    <div class="col-5 col-md-3"><label class="form-label small">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $from }}"></div>
    <div class="col-5 col-md-3"><label class="form-label small">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}"></div>
    <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</div></form>
<div class="row g-3">
    <div class="col-lg-7"><div class="card"><div class="card-header bg-white fw-semibold">خدمات نفّذها ({{ $services->count() }}) — نصيبه <span class="num">{{ money($services->sum('share_amount')) }}</span></div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>الفاتورة</th><th>الخدمة</th><th class="num">القيمة</th><th class="num">نصيبه</th></tr></thead><tbody>
            @forelse ($services as $s)
                <tr><td><a href="{{ route('sales.show', $s->invoice) }}" class="num">{{ $s->invoice->number }}</a><div class="small text-muted num">{{ $s->invoice->invoice_date->format('Y-m-d') }}</div></td>
                    <td>{{ $s->description }} <span class="small text-muted">{{ $s->typeLabel() }}</span></td><td class="num">{{ amount($s->net_total) }}</td><td class="num">{{ amount($s->share_amount) }}</td></tr>
            @empty<tr><td colspan="4" class="text-muted text-center small py-3">لا يوجد</td></tr>@endforelse
            </tbody></table></div></div></div>
    <div class="col-lg-5"><div class="card"><div class="card-header bg-white fw-semibold">عمولات البيع — <span class="num">{{ money($commissions->sum('amount')) }}</span></div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>الوردية</th><th>القاعدة</th><th class="num">المبيعات</th><th class="num">العمولة</th></tr></thead><tbody>
            @forelse ($commissions as $c)
                <tr><td><a href="{{ route('shifts.show', $c->shift) }}" class="num">{{ $c->shift->number }}</a><div class="small text-muted num">{{ $c->shift->close_date?->format('Y-m-d') }}</div></td>
                    <td>{{ $c->rule->name }}</td><td class="num">{{ amount($c->sales) }}</td><td class="num">{{ amount($c->amount) }}</td></tr>
            @empty<tr><td colspan="4" class="text-muted text-center small py-3">لا يوجد</td></tr>@endforelse
            </tbody></table></div></div></div>
</div>
@endsection
