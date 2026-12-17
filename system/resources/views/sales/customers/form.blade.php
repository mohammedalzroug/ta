@extends('layouts.app')
@section('title', $customer->exists ? 'تعديل عميل' : 'عميل جديد')
@section('content')
<x-page-header :title="$customer->exists ? 'تعديل العميل: '.$customer->name : 'عميل جديد'" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}">
    @csrf @if ($customer->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-12 col-md-7"><label class="form-label">اسم العميل</label><input class="form-control" name="name" value="{{ old('name', $customer->name) }}" required maxlength="150"></div>
        <div class="col-12 col-md-5"><label class="form-label">رقم الهاتف <span class="text-danger">*</span></label><input class="form-control num" name="phone" value="{{ old('phone', $customer->phone) }}" required maxlength="30" inputmode="tel"></div>
        @if (! $customer->exists)
            <div class="col-12"><label class="form-label">عملة الحساب</label>
                <div class="d-flex gap-3">
                    <div class="form-check"><input class="form-check-input" type="radio" name="currency_code" value="LYD" id="cur-lyd" @checked(old('currency_code', 'LYD') === 'LYD')><label class="form-check-label" for="cur-lyd">دينار</label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="currency_code" value="USD" id="cur-usd" @checked(old('currency_code') === 'USD')><label class="form-check-label" for="cur-usd">دولار — عميل جملة بالدولار</label></div>
                </div>
                <div class="form-text">لا تتغير العملة بعد فتح الحساب. يُنشأ للعميل حساب فرعي تلقائياً تحت "العملاء".</div>
            </div>
        @else
            <div class="col-12 small text-muted">العملة: <b>{{ $customer->isForeign() ? 'دولار' : 'دينار' }}</b> — الحساب: {{ $customer->account->fullName() }}</div>
        @endif
        <div class="col-6 col-md-4"><label class="form-label">مدة السداد (يوم)</label><input class="form-control num" name="payment_days" type="number" min="0" max="365" value="{{ old('payment_days', $customer->payment_days ?? 30) }}"></div>
        <div class="col-6 col-md-4"><label class="form-label">سقف الدين</label><input class="form-control num" name="credit_limit" value="{{ old('credit_limit', $customer->credit_limit ? rtrim(rtrim($customer->credit_limit, '0'), '.') : '') }}" inputmode="decimal" placeholder="بلا سقف"></div>
        <div class="col-12 col-md-4"><label class="form-label">العنوان</label><input class="form-control" name="address" value="{{ old('address', $customer->address) }}" maxlength="255"></div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $customer->notes) }}" maxlength="500"></div>
        @if (! $customer->exists)
            <div class="col-12"><hr class="my-1"><b class="small">رصيد افتتاحي (اختياري)</b> <span class="small text-muted">— الدين على العميل يوم بدء العمل. اكتبه بالسالب إذا كان له رصيد دائن (دفعة مقدمة).</span></div>
            <div class="col-6 col-md-4"><label class="form-label">المبلغ (بعملة العميل)</label><input class="form-control num" name="opening_balance" value="{{ old('opening_balance') }}" inputmode="decimal"></div>
            <div class="col-6 col-md-4"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="opening_date" value="{{ old('opening_date', now()->toDateString()) }}"></div>
            <div class="col-6 col-md-4"><label class="form-label">سعر الصرف (للدولار)</label><input class="form-control num" name="opening_rate" value="{{ old('opening_rate') }}" inputmode="decimal" placeholder="سعر اليوم"></div>
        @else
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $customer->is_active))><label class="form-check-label" for="act">نشط</label></div></div>
        @endif
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
