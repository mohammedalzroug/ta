@extends('layouts.app')
@section('title', $supplier->exists ? 'تعديل مورد' : 'مورد جديد')
@section('content')
<x-page-header :title="$supplier->exists ? 'تعديل المورد: '.$supplier->name : 'مورد جديد'" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}">
    @csrf @if ($supplier->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-12 col-md-7"><label class="form-label">اسم المورد</label><input class="form-control" name="name" value="{{ old('name', $supplier->name) }}" required maxlength="150"></div>
        <div class="col-12 col-md-5"><label class="form-label">رقم الهاتف <span class="text-danger">*</span></label><input class="form-control num" name="phone" value="{{ old('phone', $supplier->phone) }}" required maxlength="30" inputmode="tel"></div>
        @if (! $supplier->exists)
            <div class="col-12"><label class="form-label">عملة الحساب</label>
                <div class="d-flex gap-3">
                    <div class="form-check"><input class="form-check-input" type="radio" name="currency_code" value="LYD" id="cur-lyd" @checked(old('currency_code', 'LYD') === 'LYD')><label class="form-check-label" for="cur-lyd">دينار — مورد محلي</label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="currency_code" value="USD" id="cur-usd" @checked(old('currency_code') === 'USD')><label class="form-check-label" for="cur-usd">دولار — مورد خارجي</label></div>
                </div>
                <div class="form-text">لا تتغير العملة بعد فتح الحساب. يُنشأ للمورد حساب فرعي تلقائياً تحت {{ '"الموردون المحليون" أو "الموردون الخارجيون"' }}.</div>
            </div>
        @else
            <div class="col-12 small text-muted">العملة: <b>{{ $supplier->isForeign() ? 'دولار' : 'دينار' }}</b> — الحساب: {{ $supplier->account->fullName() }}</div>
        @endif
        <div class="col-6 col-md-4"><label class="form-label">مدة السداد (يوم)</label><input class="form-control num" name="payment_days" type="number" min="0" max="365" value="{{ old('payment_days', $supplier->payment_days ?? 30) }}"></div>
        <div class="col-12 col-md-8"><label class="form-label">العنوان</label><input class="form-control" name="address" value="{{ old('address', $supplier->address) }}" maxlength="255"></div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes', $supplier->notes) }}" maxlength="500"></div>
        @if (! $supplier->exists)
            <div class="col-12"><hr class="my-1"><b class="small">رصيد افتتاحي (اختياري)</b> <span class="small text-muted">— المبلغ المستحق للمورد يوم بدء العمل. اكتبه بالسالب إذا كان دفعة مقدمة له.</span></div>
            <div class="col-6 col-md-4"><label class="form-label">المبلغ (بعملة المورد)</label><input class="form-control num" name="opening_balance" value="{{ old('opening_balance') }}" inputmode="decimal"></div>
            <div class="col-6 col-md-4"><label class="form-label">التاريخ</label><input type="date" class="form-control" name="opening_date" value="{{ old('opening_date', now()->toDateString()) }}"></div>
            <div class="col-6 col-md-4"><label class="form-label">سعر الصرف (للدولار)</label><input class="form-control num" name="opening_rate" value="{{ old('opening_rate') }}" inputmode="decimal" placeholder="سعر اليوم"></div>
        @else
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $supplier->is_active))><label class="form-check-label" for="act">نشط</label></div></div>
        @endif
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
