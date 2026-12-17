@extends('layouts.app')
@section('title', 'مرتبات '.$p->month)
@section('content')
@php $draft = $p->status === 'draft'; $cols = ['base_salary' => 'الأساسي', 'bonus' => 'مكافأة', 'advance_deduction' => 'سلف', 'shortage_deduction' => 'عجز', 'customer_deduction' => 'مشتريات', 'penalty' => 'جزاء']; @endphp
<x-page-header :title="'كشف مرتبات '.$p->month">
    <span class="badge fs-6 {{ ['draft' => 'text-bg-warning', 'posted' => 'text-bg-info', 'paid' => 'text-bg-success'][$p->status] }}">{{ $p->statusLabel() }}</span>
    <button onclick="print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button>
    <a href="{{ route('payroll.index') }}" class="btn btn-light"><i class="bi bi-list"></i></a>
</x-page-header>
<form method="POST" action="{{ route('payroll.update', $p) }}" id="pform">@csrf @method('PUT')
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle payroll-table small">
    <thead><tr><th>الموظف</th>
        <th class="num">الأساسي</th><th class="num">مكافأة</th><th class="num">عمولات</th><th class="num">نصيب فني</th><th class="num">الإجمالي</th>
        <th class="num">سلف</th><th class="num">عجز</th><th class="num">مشتريات</th><th class="num">جزاء</th><th class="num">الصافي</th></tr></thead>
    <tbody>
    @foreach ($p->lines as $l)
        <tr>
            <td class="text-nowrap"><a href="{{ route('employees.show', $l->employee) }}">{{ $l->employee->name }}</a><div class="small text-muted">{{ $l->employee->job_title }}</div>
                @if ($draft)<input class="form-control form-control-sm mt-1" style="min-width:110px" name="lines[{{ $l->id }}][notes]" value="{{ $l->notes }}" placeholder="ملاحظة" maxlength="200">@elseif ($l->notes)<div class="small">{{ $l->notes }}</div>@endif</td>
            @foreach (['base_salary', 'bonus'] as $k)
                <td class="num">@if ($draft)<input class="form-control form-control-sm num" style="width:78px" name="lines[{{ $l->id }}][{{ $k }}]" value="{{ (float) $l->{$k} ?: '' }}" inputmode="decimal">@else{{ amount($l->{$k}) }}@endif</td>
            @endforeach
            <td class="num">{{ amount($l->commissions) }}</td><td class="num">{{ amount($l->technician_shares) }}</td><td class="num fw-semibold">{{ amount($l->gross) }}</td>
            @foreach (['advance_deduction', 'shortage_deduction', 'customer_deduction', 'penalty'] as $k)
                <td class="num">@if ($draft)<input class="form-control form-control-sm num" style="width:68px" name="lines[{{ $l->id }}][{{ $k }}]" value="{{ (float) $l->{$k} ?: '' }}" inputmode="decimal">@else{{ amount($l->{$k}) }}@endif</td>
            @endforeach
            <td class="num fw-bold {{ (float) $l->net < 0 ? 'text-danger' : '' }}">{{ amount($l->net) }}</td>
        </tr>
    @endforeach
    <tr class="row-total"><td>المجموع</td>
        @foreach (['base_salary', 'bonus', 'commissions', 'technician_shares', 'gross', 'advance_deduction', 'shortage_deduction', 'customer_deduction', 'penalty', 'net'] as $k)
            <td class="num">{{ amount(\App\Support\Money::fromMinor($p->lines->sum(fn ($l) => \App\Support\Money::toMinor($l->{$k})))) }}</td>
        @endforeach</tr>
    </tbody>
</table></div></div>
@if ($draft)
    <div class="d-flex flex-wrap gap-2 no-print">
        <button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat"></i> حفظ وإعادة الحساب</button>
        <button type="submit" form="postform" class="btn btn-brand"><i class="bi bi-check2-circle"></i> ترحيل الكشف (استحقاق)</button>
        <button type="submit" form="delform" class="btn btn-outline-danger ms-auto"><i class="bi bi-trash3"></i> حذف المسودة</button>
    </div>
    <div class="small text-muted mt-2">الاستقطاع لا يزيد عن رصيد الموظف في السلف أو العجز أو دينه كعميل. الجزاءات تذهب لإيراد «جزاءات الموظفين».</div>
@endif
</form>
@if ($draft)
    <form method="POST" action="{{ route('payroll.post', $p) }}" id="postform" onsubmit="return confirm('ترحيل الكشف؟ لن يمكن تعديله بعد ذلك.')">@csrf</form>
    <form method="POST" action="{{ route('payroll.destroy', $p) }}" id="delform" onsubmit="return confirm('حذف المسودة؟')">@csrf @method('DELETE')</form>
@endif
@if ($p->status !== 'draft')
<div class="card mb-3 no-print" style="max-width:760px">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-wallet"></i> صرف المرتبات بسند دفع</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>الموظف</th><th class="num">صافي الكشف</th><th class="num">المستحق حالياً</th><th></th></tr></thead>
        <tbody>
        @foreach ($p->lines as $l)
            <tr><td>{{ $l->employee->name }}</td><td class="num">{{ amount($l->net) }}</td>
                <td class="num fw-semibold {{ (float) $due[$l->id] > 0 ? '' : 'text-success' }}">{{ (float) $due[$l->id] > 0 ? amount($due[$l->id]) : 'مصروف' }}</td>
                <td class="text-end">@can('payroll.pay')@if ((float) $due[$l->id] > 0)<a href="{{ route('vouchers.create', ['type' => 'salary', 'employee_id' => $l->employee_id]) }}" class="btn btn-sm btn-brand"><i class="bi bi-cash-stack"></i> صرف</a>@endif @endcan</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="card-footer bg-white small text-muted">الصافي يُرحّل إلى حساب «مستحقات» كل موظف ويبقى فيه حتى يُصرف بسند صرف مرتب (كاملاً أو على دفعات). المستحق الحالي يشمل أي أرصدة سابقة.</div>
</div>
@endif
<div class="small text-muted mt-3">
    @if ($p->journalEntry)قيد الاستحقاق: @can('journal.view')<a href="{{ route('journal.show', $p->journalEntry) }}" class="num">{{ $p->journalEntry->number }}</a>@else<span class="num">{{ $p->journalEntry->number }}</span>@endcan @endif
    @if ($p->payEntry) · قيد الصرف من {{ $p->payAccount?->name }}: @can('journal.view')<a href="{{ route('journal.show', $p->payEntry) }}" class="num">{{ $p->payEntry->number }}</a>@else<span class="num">{{ $p->payEntry->number }}</span>@endcan @endif
</div>
@endsection
