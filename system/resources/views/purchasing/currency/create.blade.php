@extends('layouts.app')
@section('title', 'شراء دولار')
@section('content')
<x-page-header title="شراء دولار من الصراف" />
<div class="alert alert-info small py-2" style="max-width:640px">الخطوة 1: دفع الدينار للصراف ← مدين وسيط شراء العملة / دائن الصندوق. الخطوة 2: استلام الدولار ← مدين خزنة الدولار / دائن الوسيط. إذا استلمت الدولار فوراً فعّل "استلمت الدولار الآن".</div>
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ route('currency.store') }}" onsubmit="return confirm('تسجيل عملية شراء العملة؟')">
    @csrf
    <div class="row g-3">
        <div class="col-6"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="exchange_date" value="{{ old('exchange_date', now()->toDateString()) }}" required></div>
        <div class="col-6"><label class="form-label">الصراف</label><input class="form-control" name="exchanger" value="{{ old('exchanger') }}" maxlength="150"></div>
        <div class="col-6"><label class="form-label">المبلغ بالدولار</label><input class="form-control num" name="usd_amount" id="usd" value="{{ old('usd_amount') }}" inputmode="decimal" required></div>
        <div class="col-6"><label class="form-label">سعر الشراء</label><input class="form-control num" name="rate" id="rate" value="{{ old('rate', $rate) }}" inputmode="decimal" required></div>
        <div class="col-12"><div class="p-2 bg-light rounded">يُدفع للصراف: <b class="num fs-5" id="lyd">0.000</b> د.ل</div></div>
        <div class="col-12 col-md-6"><label class="form-label">يُدفع الدينار من</label>
            <select class="form-select" name="pay_account_id">@foreach ($lydAccounts as $a)<option value="{{ $a->id }}" @selected(old('pay_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-6"><label class="form-label">يُستلم الدولار في</label>
            <select class="form-select" name="safe_account_id">@foreach ($usdAccounts as $a)<option value="{{ $a->id }}" @selected(old('safe_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="receive_now" value="1" id="now" @checked(old('receive_now', true))><label class="form-check-label" for="now">استلمت الدولار الآن</label></div></div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="500"></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('currency.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => {
    const n = v => parseFloat(String(v || '').replace(/,/g, '')) || 0, f = () => document.getElementById('lyd').textContent = (n(usd.value) * n(rate.value)).toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});
    const usd = document.getElementById('usd'), rate = document.getElementById('rate');
    usd.addEventListener('input', f); rate.addEventListener('input', f); f();
})();
</script>
@endpush
@endsection
