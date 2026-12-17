@extends('layouts.app')
@section('title', 'تحصيل شركات التوصيل')
@section('content')
<x-page-header title="تحصيل مبالغ التوصيل"><a href="{{ route('delivery.index') }}" class="btn btn-light"><i class="bi bi-truck"></i> الطلبات</a></x-page-header>
@if (! $company)
<div class="alert alert-info">لا توجد شركات توصيل. أضفها من <a href="{{ route('delivery-companies.index') }}">شركات التوصيل</a>.</div>
@else
<form class="card p-2 mb-2"><div class="d-flex gap-2 align-items-center">
    <span class="small text-muted">الشركة</span>
    <select class="form-select form-select-sm" name="company" style="max-width:260px" onchange="this.form.submit()">@foreach ($companies as $c)<option value="{{ $c->id }}" @selected($company->id === $c->id)>{{ $c->name }}</option>@endforeach</select>
    <span class="small ms-auto">رصيد الشركة: <b class="num">{{ money($balance) }}</b></span>
</div></form>
<form method="POST" action="{{ route('delivery.settle', $company) }}" id="setform">@csrf
<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th><input type="checkbox" class="form-check-input" id="all"></th><th>الفاتورة</th><th>المستلم</th><th>الحالة</th><th class="num">القيمة</th><th class="num" style="width:110px">العمولة</th></tr></thead>
    @forelse ($orders as $o)
        <tr>
            <td><input type="checkbox" class="form-check-input pick" name="orders[{{ $o->id }}][selected]" value="1" data-amount="{{ $o->amount }}"></td>
            <td class="num">{{ $o->invoice->number }}<div class="small text-muted">{{ $o->invoice->invoice_date->format('Y-m-d') }}</div></td>
            <td class="small">{{ $o->recipient_name }} <span class="num text-muted">{{ $o->recipient_phone }}</span></td>
            <td><span class="badge text-bg-{{ $o->statusColor() }}">{{ $o->statusLabel() }}</span></td>
            <td class="num">{{ amount($o->amount) }}</td>
            <td><input class="form-control form-control-sm num fee" name="orders[{{ $o->id }}][fee]" value="{{ (float) $o->fee }}" inputmode="decimal"></td>
        </tr>
    @empty<tr><td colspan="6" class="text-center text-muted py-4">لا توجد طلبيات غير محصّلة لدى {{ $company->name }}</td></tr>@endforelse
</table></div></div>
@if ($orders->count())
<div class="card p-3" style="max-width:640px"><div class="row g-2">
    <div class="col-6"><label class="form-label small">التاريخ</label><input type="date" class="form-control" name="settle_date" value="{{ now()->toDateString() }}" required></div>
    <div class="col-6"><label class="form-label small">استُلم في</label><select class="form-select" name="account_id" required>@foreach ($money as $a)<option value="{{ $a->id }}" @selected(str_starts_with((string) $a->system_key, 'revenue_safe.'))>{{ $a->name }}</option>@endforeach</select></div>
    <div class="col-12"><input class="form-control form-control-sm" name="notes" placeholder="ملاحظات (رقم كشف الشركة مثلاً)"></div>
    <div class="col-12 d-flex justify-content-between"><span>الإجمالي <b class="num" id="g">0</b></span><span>العمولة <b class="num" id="f">0</b></span><span>الصافي المستلم <b class="num text-success fs-5" id="n">0</b></span></div>
    <div class="col-12"><button class="btn btn-brand w-100" id="go" disabled><i class="bi bi-cash-stack"></i> ترحيل التحصيل</button></div>
</div></div>
@endif
</form>
@endif
@if ($settlements->count())
<div class="card mt-3"><div class="card-header bg-white fw-semibold">آخر التحصيلات</div><table class="table table-sm mb-0">
    @foreach ($settlements as $s)<tr><td><a href="{{ route('delivery.settlements.show', $s) }}" class="num">{{ $s->number }}</a></td><td class="num small">{{ $s->settle_date->format('Y-m-d') }}</td><td>{{ $s->company->name }}</td><td class="num">{{ amount($s->net) }}</td></tr>@endforeach
</table></div>
@endif
@push('scripts')
<script>
(() => {
    const form = document.getElementById('setform'); if (!form) return;
    const n = v => parseFloat(v) || 0, f3 = v => v.toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    function calc() {
        let g = 0, f = 0;
        form.querySelectorAll('.pick').forEach(c => { if (c.checked) { g += n(c.dataset.amount); f += n(c.closest('tr').querySelector('.fee').value); } });
        document.getElementById('g').textContent = f3(g); document.getElementById('f').textContent = f3(f); document.getElementById('n').textContent = f3(g - f);
        const go = document.getElementById('go'); if (go) go.disabled = g <= 0;
    }
    form.addEventListener('input', calc); form.addEventListener('change', calc);
    document.getElementById('all')?.addEventListener('change', e => { form.querySelectorAll('.pick').forEach(c => c.checked = e.target.checked); calc(); });
    form.addEventListener('submit', e => { if (!confirm('ترحيل تحصيل الطلبيات المختارة؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
