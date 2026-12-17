@extends('layouts.app')
@section('title', 'مردود مشتريات')
@section('content')
@php
    $usd = $inv->currency_code === 'USD';
    $d = $usd ? 2 : 3;
    $refund = old('refund_type', $inv->supplier_id ? 'supplier' : 'cash');
@endphp
<x-page-header title="مردود مشتريات">
    <a href="{{ route('purchases.show', $inv) }}" class="btn btn-light"><i class="bi bi-arrow-right"></i> الفاتورة</a>
</x-page-header>
<form method="POST" action="{{ route('purchase-returns.store', $inv) }}" id="retform">
@csrf
<div class="card p-3 mb-3">
    <div class="row g-2 small mb-2">
        <div class="col-6 col-md-3"><span class="text-muted">الفاتورة:</span> <a href="{{ route('purchases.show', $inv) }}" class="num fw-semibold">{{ $inv->number }}</a></div>
        <div class="col-6 col-md-3"><span class="text-muted">المورد:</span> <b>{{ $inv->partyName() }}</b></div>
        <div class="col-6 col-md-3"><span class="text-muted">المستودع:</span> <b>{{ $inv->warehouse->name }}</b></div>
        @if ($usd)<div class="col-6 col-md-3"><span class="text-muted">سعر الصرف:</span> <b class="num">{{ rtrim(rtrim($inv->fx_rate, '0'), '.') }}</b></div>@endif
    </div>
    <div class="row g-3">
        <div class="col-6 col-md-3"><label class="form-label">تاريخ المردود</label><input type="date" class="form-control" name="return_date" value="{{ old('return_date', now()->toDateString()) }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">الاسترداد</label>
            <select class="form-select" name="refund_type" id="rtype">
                @if ($inv->supplier_id)<option value="supplier" @selected($refund === 'supplier')>خصم من حساب المورد</option>@endif
                @if (! $usd)<option value="cash" @selected($refund === 'cash')>استرداد نقدي</option>@endif
            </select>
        </div>
        @if (! $usd)
        <div class="col-12 col-md-5 {{ $refund === 'cash' ? '' : 'd-none' }}" id="accbox"><label class="form-label">يُستلم المبلغ في</label>
            <select class="form-select" name="refund_account_id">
                @foreach ($moneyAccounts as $a)<option value="{{ $a->id }}" @selected(old('refund_account_id', $inv->pay_account_id) == $a->id)>{{ $a->name }}</option>@endforeach
            </select>
        </div>
        @endif
    </div>
</div>

<div class="card mb-3"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الصنف</th><th class="num d-none d-md-table-cell">المشترى</th><th class="num d-none d-md-table-cell">أُرجع سابقاً</th><th class="num">السعر {{ $usd ? '$' : '' }}</th><th style="width:110px">كمية المردود</th><th class="num">القيمة</th></tr></thead>
    <tbody>
    @foreach ($inv->lines as $l)
        @php $avail = $l->qty - ($returned[$l->id] ?? 0); @endphp
        <tr>
            <td><a href="{{ route('items.show', $l->item) }}" data-item-quick="{{ $l->item_id }}">{{ $l->item->name }}</a>
                <div class="small text-muted">متاح للإرجاع: <span class="num">{{ $avail }}</span><span class="d-md-none"> من <span class="num">{{ $l->qty }}</span></span></div>
                @if ($l->item->track_imei && $avail > 0)<input class="form-control form-control-sm mt-1 num" name="lines[{{ $l->id }}][imei]" value="{{ old("lines.{$l->id}.imei") }}" placeholder="IMEI (اختياري)">@endif
            </td>
            <td class="num d-none d-md-table-cell">{{ $l->qty }}</td>
            <td class="num d-none d-md-table-cell">{{ $returned[$l->id] ?? 0 }}</td>
            <td class="num">{{ amount($l->unit_price, $d) }}</td>
            <td><input class="form-control form-control-sm num rq" name="lines[{{ $l->id }}][qty]" value="{{ old("lines.{$l->id}.qty") }}" inputmode="numeric" data-max="{{ $avail }}" data-price="{{ $l->unit_price }}" @disabled($avail <= 0) placeholder="0"></td>
            <td class="num rv"></td>
        </tr>
    @endforeach
    <tr class="row-total"><td colspan="3" class="d-none d-md-table-cell">المجموع</td><td class="d-md-none">المجموع</td><td class="num" id="rqt"></td><td class="num" id="rtot"></td></tr>
    </tbody>
</table>
</div></div>

<div class="card p-3 mb-3">
    <label class="form-label">ملاحظات / سبب الإرجاع</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500">
    <div class="form-text">يُرجع الصنف بسعر الشراء ويُخصم من حساب المورد{{ $usd ? ' بسعر صرف الفاتورة' : '' }}. يخرج من المخزون بتكلفته الفعلية، والفرق (مثل نصيب الشحن) يُقيَّد في «فروقات مردودات المشتريات».</div>
</div>
<div class="d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-arrow-return-left"></i> ترحيل المردود</button><a href="{{ route('purchases.show', $inv) }}" class="btn btn-light">إلغاء</a></div>
</form>
@push('scripts')
<script>
(() => {
    const f = document.getElementById('retform'), dec = {{ $d }};
    const fmt = v => v.toLocaleString('en-US', {minimumFractionDigits: dec, maximumFractionDigits: dec});
    function calc() {
        let q = 0, t = 0;
        f.querySelectorAll('.rq').forEach(i => {
            let v = parseInt(i.value || '0', 10) || 0;
            i.classList.toggle('is-invalid', v < 0 || v > +i.dataset.max);
            const val = v * parseFloat(i.dataset.price);
            i.closest('tr').querySelector('.rv').textContent = v ? fmt(val) : '';
            q += v; t += val;
        });
        document.getElementById('rqt').textContent = q || '';
        document.getElementById('rtot').textContent = q ? fmt(t) + ' {{ $usd ? '$' : 'د.ل' }}' : '';
    }
    f.addEventListener('input', calc); calc();
    const rt = document.getElementById('rtype'), box = document.getElementById('accbox');
    if (rt && box) rt.addEventListener('change', () => box.classList.toggle('d-none', rt.value !== 'cash'));
    f.addEventListener('submit', e => { if (!confirm('ترحيل المردود وإخراج الكميات من المخزون؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
