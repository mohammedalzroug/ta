@extends('layouts.app')
@section('title', 'قبض من عميل')
@section('content')
<x-page-header title="قبض من عميل" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ route('customer-receipts.store') }}" id="rcform">
    @csrf
    <div class="row g-3">
        <div class="col-12"><label class="form-label">العميل</label>
            <select class="form-select" name="customer_id" id="cust" required>
                <option value="">— اختر —</option>
                @foreach ($customers as $c)<option value="{{ $c->id }}" data-cur="{{ $c->currency_code }}" @selected(old('customer_id', $selected?->id) == $c->id)>{{ $c->name }} — {{ $c->phone }}{{ $c->isForeign() ? ' ($)' : '' }}</option>@endforeach
            </select>
            @if ($selected && $balance)<div class="form-text">الدين على العميل: <b class="num">{{ money($balance['amount'], $selected->currency_code) }}</b>@if ($selected->isForeign()) — بالدينار <span class="num">{{ money($balance['base']) }}</span>@endif</div>@endif
        </div>
        <div class="col-6"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="receipt_date" value="{{ old('receipt_date', now()->toDateString()) }}" required></div>
        <div class="col-6"><label class="form-label">المبلغ (<span id="curlbl">بعملة العميل</span>)</label><input class="form-control num" name="amount" value="{{ old('amount') }}" inputmode="decimal" required></div>
        <div class="col-12"><label class="form-label">يُستلم في</label>
            <select class="form-select" name="account_id" id="acc" required>
                @foreach ($lydAccounts as $a)<option value="{{ $a->id }}" data-cur="LYD" @selected(old('account_id') == $a->id)>{{ $a->name }}</option>@endforeach
                @foreach ($usdAccounts as $a)<option value="{{ $a->id }}" data-cur="USD" @selected(old('account_id') == $a->id)>{{ $a->name }}</option>@endforeach
            </select></div>
        <div class="col-6 d-none" id="rate-box"><label class="form-label">سعر الصرف اليوم</label><input class="form-control num" name="fx_rate" value="{{ old('fx_rate', $rate) }}" inputmode="decimal">
            <div class="form-text">يُخصم من العميل بمتوسط سعر ديونه، والفرق إلى فروقات الصرف تلقائياً.</div></div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تسجيل القبض</button><a href="{{ url()->previous() }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => {
    const cust = document.getElementById('cust'), acc = document.getElementById('acc');
    const cur = cust.selectedOptions[0]?.dataset.cur || 'LYD';
    [...acc.options].forEach(o => o.hidden = o.dataset.cur !== cur);
    if (acc.selectedOptions[0]?.hidden) acc.value = [...acc.options].find(o => !o.hidden)?.value || '';
    document.getElementById('curlbl').textContent = cur === 'USD' ? 'دولار' : 'دينار';
    document.getElementById('rate-box').classList.toggle('d-none', cur !== 'USD');
    cust.addEventListener('change', () => { if (cust.value) location = @json(route('customer-receipts.create')) + '?customer_id=' + cust.value; });
    document.getElementById('rcform').addEventListener('submit', e => { if (!confirm('تسجيل القبض وترحيل قيده؟')) e.preventDefault(); });
})();
</script>
@endpush
@endsection
