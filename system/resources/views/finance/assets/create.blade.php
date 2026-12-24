@extends('layouts.app')
@section('title', 'أصل ثابت جديد')
@section('content')
<x-page-header title="تسجيل أصل ثابت" />
<div class="card p-3" style="max-width:720px">
<form method="POST" action="{{ route('assets.store') }}">@csrf
    <div class="row g-3">
        <div class="col-12 col-md-8"><label class="form-label">اسم الأصل</label><input class="form-control" name="name" value="{{ old('name') }}" required placeholder="مثال: واجهة زجاجية للعرض"></div>
        <div class="col-12 col-md-4"><label class="form-label">التصنيف</label>
            <select class="form-select" name="asset_category_id" required>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('asset_category_id') == $c->id)>{{ $c->name }} ({{ (float) $c->rate }}%)</option>@endforeach</select></div>
        <div class="col-6 col-md-4"><label class="form-label">تاريخ الاقتناء</label><input type="date" class="form-control" name="acquired_at" value="{{ old('acquired_at', now()->toDateString()) }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">التكلفة (د.ل)</label><input class="form-control num" name="cost" value="{{ old('cost') }}" inputmode="decimal" required></div>
        <div class="col-6 col-md-4"><label class="form-label">قيمة الخردة</label><input class="form-control num" name="salvage" value="{{ old('salvage', 0) }}" inputmode="decimal"></div>
        <div class="col-6 col-md-4"><label class="form-label">الفرع</label><select class="form-select" name="branch_id">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', auth()->user()->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">طريقة التسجيل</label>
            @foreach (\App\Models\FixedAsset::FUNDING as $k => $v)
                <div class="form-check"><input class="form-check-input" type="radio" name="funding" value="{{ $k }}" id="f{{ $k }}" @checked(old('funding', 'cash') === $k)><label class="form-check-label" for="f{{ $k }}">{{ $v }}</label></div>
            @endforeach</div>
        <div class="col-12 col-md-6 fund fund-cash"><label class="form-label">يُدفع من</label><select class="form-select" name="money_account_id">@foreach ($money as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
            <div class="form-text">قيد: مدين حساب الأصل / دائن الصندوق، بتاريخ الاقتناء.</div></div>
        <div class="col-6 col-md-3 fund fund-opening"><label class="form-label">تاريخ القيد</label><input type="date" class="form-control" name="entry_date" value="{{ old('entry_date', now()->toDateString()) }}"></div>
        <div class="col-6 col-md-3 fund fund-opening"><label class="form-label">مجمع إهلاك سابق</label><input class="form-control num" name="opening_accumulated" value="{{ old('opening_accumulated', 0) }}" inputmode="decimal"></div>
        <div class="col-12 fund fund-opening form-text mt-0">للأصل الموجود قبل بدء المنظومة: مدين الأصل / دائن {{ \App\Support\OpeningCounter::account()->name }}، ومجمع إهلاكه السابق حتى تاريخ القيد.</div>
        <div class="col-12 fund fund-existing form-text">لا يُنشأ قيد: الأصل مسجّل بسند صرف على حساب الأصل. يُضاف هنا ليدخل في احتساب الإهلاك.</div>
        <div class="col-12"><label class="form-label">ملاحظات</label><input class="form-control" name="notes" value="{{ old('notes') }}" maxlength="255"></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand"><i class="bi bi-check2-circle"></i> تسجيل</button><a href="{{ route('assets.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@push('scripts')
<script>
(() => { const s = () => { const v = document.querySelector('[name=funding]:checked').value; document.querySelectorAll('.fund').forEach(e => e.classList.toggle('d-none', !e.classList.contains('fund-' + v))); };
    document.querySelectorAll('[name=funding]').forEach(r => r.addEventListener('change', s)); s(); })();
</script>
@endpush
@endsection
