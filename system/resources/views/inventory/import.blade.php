@extends('layouts.app')
@section('title', 'استيراد الرصيد الافتتاحي')
@section('content')
<x-page-header title="استيراد الرصيد الافتتاحي للمخزون من إكسل">
    <a href="{{ route('stock-docs.create', 'opening') }}" class="btn btn-light"><i class="bi bi-pencil-square"></i> إدخال يدوي</a>
</x-page-header>
<div class="row g-3">
<div class="col-12 col-lg-7">
    <div class="card p-3 mb-3">
        <div class="fw-bold mb-2"><span class="badge text-bg-primary rounded-pill">1</span> حمّل القالب واملأه</div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('stock-import.template') }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> قالب فارغ</a>
            <a href="{{ route('stock-import.template', ['items' => 1]) }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-spreadsheet"></i> قالب بأصنافي الحالية</a>
        </div>
        <div class="form-text">الأعمدة: كود الصنف، اسم الصنف، القسم، الباركود، الوحدة، <b>الكمية</b>، <b>تكلفة الوحدة</b>، سعر البيع، سعر الجملة، IMEI، الضمان بالأشهر. <b>الباركود</b> يربط الصنف تلقائياً فلا تحتاج إدخاله يدوياً لكل صنف (اجعل العمود بتنسيق نص). يمكن نسخها من تقرير المنظومة السابقة ولصقها في القالب.</div>
    </div>
    <div class="card p-3">
        <div class="fw-bold mb-2"><span class="badge text-bg-primary rounded-pill">2</span> ارفع الملف وراجع قبل الترحيل</div>
        <form method="POST" action="{{ route('stock-import.preview') }}" enctype="multipart/form-data" data-no-date-check class="row g-2">@csrf
            <div class="col-12 col-md-6"><label class="form-label">المستودع</label>
                <select class="form-select" name="warehouse_id" required>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->name }} — {{ $w->branch->name }}</option>@endforeach</select></div>
            <div class="col-12 col-md-6"><label class="form-label">تاريخ الرصيد</label><input type="date" class="form-control" name="doc_date" value="{{ old('doc_date', now()->toDateString()) }}" required>
                <div class="form-text">عادة أول يوم في استخدام المنظومة أو أول السنة المالية.</div></div>
            <div class="col-12"><label class="form-label">ملف إكسل (xlsx) أو CSV</label><input type="file" class="form-control" name="file" accept=".xlsx,.csv" required></div>
            <div class="col-12">
                @can('items.manage')<div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="create_items" value="1" id="ci" checked><label class="form-check-label" for="ci">إنشاء الأصناف غير الموجودة (والأقسام) تلقائياً</label></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="update_prices" value="1" id="up"><label class="form-check-label" for="up">تحديث أسعار البيع للأصناف الموجودة من الملف</label></div>@endcan
            </div>
            <div class="col-12"><button class="btn btn-brand"><i class="bi bi-search"></i> قراءة ومراجعة</button></div>
        </form>
    </div>
</div>
<div class="col-12 col-lg-5">
    <div class="card p-3 mb-3 small">
        <div class="fw-semibold mb-1"><i class="bi bi-info-circle"></i> القيد المحاسبي</div>
        مدين المخزون (بتكلفة الوحدة × الكمية) / دائن «{{ \App\Support\OpeningCounter::account()->name }}». لا تُنشأ فواتير مشتريات ولا تتأثر أرصدة الموردين.
        أرصدة الصناديق والمصارف والعملاء والموردين الافتتاحية تُدخل بقيد افتتاحي، ومقابلها نفس الحساب، فلا حاجة لقيد تسوية.
    </div>
    <div class="card"><div class="card-header bg-white fw-semibold small">آخر أرصدة افتتاحية</div>
        <div class="list-group list-group-flush">
        @forelse ($recent as $d)
            <a href="{{ route('stock-docs.show', $d) }}" class="list-group-item list-group-item-action d-flex justify-content-between small"><span class="num">{{ $d->number }} · {{ $d->doc_date->format('Y-m-d') }}</span><span>{{ $d->warehouse->name }} — <b class="num">{{ amount($d->total_cost) }}</b></span></a>
        @empty
            <div class="list-group-item text-muted small">لا يوجد.</div>
        @endforelse
        </div>
    </div>
</div>
</div>
@endsection
