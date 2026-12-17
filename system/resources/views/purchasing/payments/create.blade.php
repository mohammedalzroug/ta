@extends('layouts.app')
@section('title', 'سداد مورد')
@section('content')
<x-page-header title="سداد مورد" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ route('supplier-payments.store') }}" id="payform">
    @csrf
    <div class="row g-3">
        <div class="col-12"><label class="form-label">المورد</label>
            <select class="form-select" name="supplier_id" id="sup" required>
                <option value="">— اختر —</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" data-cur="{{ $s->currency_code }}" @selected(old('supplier_id', $selected?->id) == $s->id)>{{ $s->name }} ({{ $s->isForeign() ? 'دولار' : 'دينار' }})</option>@endforeach
            </select>
            @if ($selected && $balance)<div class="form-text">الرصيد المستحق: <b class="num">{{ money($balance['amount'], $selected->currency_code) }}</b>@if ($selected->isForeign()) — بالدينار <span class="num">{{ money($balance['base']) }}</span>@endif</div>@endif
        </div>
        <div class="col-6"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" required></div>
        <div class="col-6"><label class="form-label">المبلغ (<span id="curlbl">بعملة المورد</span>)</label><input class="form-control num" name="amount" value="{{ old('amount') }}" inputmode="decimal" required></div>
        <div class="col-12"><label class="form-label">يُدفع من</label>
            <select class="form-select" name="pay_account_id" id="acc" required>
                @foreach ($lydAccounts as $a)<option value="{{ $a->id }}" data-cur="LYD" @selected(old('pay_account_id') == $a->id)>{{ $a->name }}</option>@endforeach
                @foreach ($usdAccounts as $a)<option value="{{ $a->id }}" data-cur="USD" @selected(old('pay_account_id') == $a->id)>{{ $a->name }} — رصيد {{ number_format($a->usd_balance, 2) }}$ @if ($a->avg_rate)@ {{ $a->avg_rate }}@endif</option>@endforeach
            </select>
            <div class="form-text d-none" id="usdhint">المورد بالدولار: يُدفع من خزنة الدولار. يُخصم من المورد بسعر فواتيره، ويخرج من الخزنة بمتوسط تكلفة الدولار، والفرق يُقيَّد تلقائياً في <b>فروقات أسعار الصرف</b>.</div>
        </div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تسجيل السداد</button><a href="{{ url()->previous() }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => {
    const sup = document.getElementById('sup'), acc = document.getElementById('acc');
    function sync() {
        const cur = sup.selectedOptions[0]?.dataset.cur || 'LYD';
        [...acc.options].forEach(o => o.hidden = o.dataset.cur !== cur);
        if (acc.selectedOptions[0]?.hidden) acc.value = [...acc.options].find(o => !o.hidden)?.value || '';
        document.getElementById('curlbl').textContent = cur === 'USD' ? 'دولار' : 'دينار';
        document.getElementById('usdhint').classList.toggle('d-none', cur !== 'USD');
    }
    sup.addEventListener('change', () => { if (sup.value) location = @json(route('supplier-payments.create')) + '?supplier_id=' + sup.value; });
    sync();
    document.getElementById('payform').addEventListener('submit', e => { if (!confirm('تسجيل السداد وترحيل قيده؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
