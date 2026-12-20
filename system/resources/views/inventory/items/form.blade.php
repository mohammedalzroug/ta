@extends('layouts.app')
@section('title', $item->exists ? 'تعديل صنف' : 'صنف جديد')
@section('content')
<x-page-header :title="$item->exists ? 'تعديل الصنف: '.$item->name : 'صنف جديد'" />
@if ($categories->isEmpty())
    <div class="alert alert-warning">أضف قسماً أولاً من <a href="{{ route('categories.index') }}">أقسام الأصناف</a>.</div>
@endif
<div class="card p-3" style="max-width:720px">
<form method="POST" action="{{ $item->exists ? route('items.update', $item) : route('items.store') }}" enctype="multipart/form-data">
    @csrf @if ($item->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-12 col-md-8"><label class="form-label">اسم الصنف</label><input class="form-control" name="name" value="{{ old('name', $item->name) }}" required placeholder="مثال: سامسونج A15 — 128GB أسود"></div>
        <div class="col-6 col-md-4"><label class="form-label">الكود</label><input class="form-control num" name="code" value="{{ old('code', $item->code) }}" required></div>
        <div class="col-6 col-md-6"><label class="form-label">القسم</label>
            <select class="form-select" name="category_id" required>
                <option value="">— اختر —</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $item->category_id) == $c->id)>{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="col-8 col-md-4"><label class="form-label">الباركود</label><input class="form-control num" name="barcode" value="{{ old('barcode', $item->barcode) }}" placeholder="امسحه بالقارئ أو اكتبه"></div>
        <div class="col-4 col-md-2"><label class="form-label">الوحدة</label><input class="form-control" name="unit" value="{{ old('unit', $item->unit) }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">سعر البيع (د.ل)</label><input class="form-control num" name="sale_price" inputmode="decimal" value="{{ old('sale_price', $item->sale_price !== null ? amount($item->sale_price) : '') }}" required></div>
        <div class="col-6 col-md-4"><label class="form-label">سعر الجملة (د.ل)</label><input class="form-control num" name="wholesale_price" inputmode="decimal" value="{{ old('wholesale_price', $item->wholesale_price !== null ? amount($item->wholesale_price) : '') }}"></div>
        <div class="col-6 col-md-4"><label class="form-label">حد إعادة الطلب</label><input class="form-control num" name="min_qty" inputmode="numeric" value="{{ old('min_qty', $item->min_qty) }}"></div>
        <div class="col-12 col-md-6"><label class="form-label">باركودات إضافية</label>
            <textarea class="form-control num" name="extra_barcodes" rows="2" placeholder="باركود في كل سطر">{{ old('extra_barcodes', $item->exists ? $item->barcodes->pluck('barcode')->join("\n") : '') }}</textarea>
            <div class="form-text">لنفس الصنف إذا وصل بباركود مختلف. البحث والبيع يتعرف على أي منها.</div></div>
        <div class="col-12"><label class="form-label">صورة الصنف</label>
            <div class="d-flex gap-3 align-items-center">
                @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" width="64" height="64" class="rounded border object-fit-cover" alt="">@endif
                <input class="form-control" type="file" name="image" accept="image/*">
            </div>
            @if ($item->image)<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rm"><label class="form-check-label small" for="rm">حذف الصورة الحالية</label></div>@endif
            <div class="form-text">تظهر في شاشة الاختصارات بنقطة البيع. من الهاتف يمكنك التصوير مباشرة.</div>
        </div>
        <div class="col-12"><label class="form-label">وصف</label><input class="form-control" name="description" value="{{ old('description', $item->description) }}"></div>
        <div class="col-12">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_spare_part" value="1" id="sp" @checked(old('is_spare_part', $item->is_spare_part))><label class="form-check-label" for="sp">قطعة غيار (تظهر في فواتير الصيانة)</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="track_imei" value="1" id="im" @checked(old('track_imei', $item->track_imei))><label class="form-check-label" for="im">إظهار حقل IMEI في الفواتير (اختياري — ليس شرطاً للبيع)</label></div>
            <div class="border rounded p-2 my-2">
                @php $hasW = old('has_warranty', $item->hasWarranty()); @endphp
                <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="has_warranty" value="1" id="hw" @checked($hasW) onchange="document.getElementById('wbox').classList.toggle('d-none', !this.checked)"><label class="form-check-label" for="hw"><i class="bi bi-shield-check"></i> عليه ضمان (اختياري — غالباً للهواتف)</label></div>
                <div class="row g-2 mt-1 {{ $hasW ? '' : 'd-none' }}" id="wbox">
                    <div class="col-6 col-md-3"><label class="form-label small">مدة الضمان</label><input class="form-control num" name="warranty_period" inputmode="numeric" value="{{ old('warranty_period', $item->warranty_period ?: 12) }}"></div>
                    <div class="col-6 col-md-3"><label class="form-label small">الوحدة</label><select class="form-select" name="warranty_unit">@foreach (\App\Models\Item::WARRANTY_UNITS as $k => [$one])<option value="{{ $k }}" @selected(old('warranty_unit', $item->warranty_unit ?? 'month') === $k)>{{ $one }}</option>@endforeach</select></div>
                    <div class="col-12 form-text">يبدأ الضمان من تاريخ فاتورة البيع، ويظهر في الفاتورة وفي «قائمة الضمانات» للتحقق عند رجوع الزبون.</div>
                </div>
            </div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $item->is_active))><label class="form-check-label" for="act">نشط</label></div>
            <input type="hidden" name="web_visible" value="0">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="web_visible" value="1" id="webv" @checked(old('web_visible', $item->web_visible ?? true))><label class="form-check-label" for="webv">يظهر في الموقع الإلكتروني (عند تفعيل الربط)</label></div>
        </div>
    </div>
    <div class="mt-3 d-flex flex-wrap gap-2">
        <button class="btn btn-brand">حفظ</button>
        @unless ($item->exists)<button class="btn btn-outline-secondary" name="after" value="new">حفظ وإضافة صنف آخر</button>@endunless
        <a href="{{ $item->exists ? route('items.show', $item) : route('items.index') }}" class="btn btn-light">إلغاء</a>
    </div>
</form>
@if ($item->exists)
    <form method="POST" action="{{ route('items.destroy', $item) }}" class="mt-3 border-top pt-3" onsubmit="return confirm('حذف الصنف نهائياً؟')">
        @csrf @method('DELETE')
        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> حذف الصنف</button>
        <span class="small text-muted">يُسمح فقط إذا لم تكن له حركات.</span>
    </form>
@endif
</div>
@endsection
