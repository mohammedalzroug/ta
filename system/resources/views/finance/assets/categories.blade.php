@extends('layouts.app')
@section('title', 'تصنيفات الأصول')
@section('content')
<x-page-header title="تصنيفات الأصول ونسب الإهلاك" />
<div class="alert alert-warning small"><i class="bi bi-info-circle"></i> النسب المبدئية مقترحة للتجربة. راجعها مع محاسبك القانوني أو مع جدول نسب الاستهلاك في اللائحة التنفيذية لقانون ضرائب الدخل الليبي، ثم عدّلها هنا. تغيير النسبة يطبَّق على الإهلاك القادم فقط.</div>
<div class="row g-3">
<div class="col-12 col-xl-8">
<div class="card"><div class="table-responsive">
<table class="table table-sm align-middle mb-0">
    <thead><tr><th>التصنيف</th><th style="width:110px">النسبة السنوية %</th><th>حساب الأصل</th><th>حساب المجمع</th><th>أصول</th><th></th></tr></thead>
    <tbody>
    @foreach ($categories as $c)
        <tr><form method="POST" action="{{ route('asset-categories.update', $c) }}">@csrf @method('PUT')
            <td><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required></td>
            <td><input class="form-control form-control-sm num" name="rate" value="{{ (float) $c->rate }}" inputmode="decimal" required></td>
            <td class="small"><span class="num">{{ $c->assetAccount->code }}</span> {{ $c->assetAccount->name }}</td>
            <td class="small"><span class="num">{{ $c->accumAccount->code }}</span> {{ $c->accumAccount->name }}</td>
            <td class="num">{{ $c->assets_count }}</td>
            <td class="text-nowrap"><input type="hidden" name="is_active" value="1"><button class="btn btn-sm btn-outline-secondary">حفظ</button></td>
        </form></tr>
    @endforeach
    </tbody>
</table></div></div>
</div>
<div class="col-12 col-xl-4">
    <div class="card p-3">
        <div class="fw-bold mb-2">تصنيف جديد</div>
        <form method="POST" action="{{ route('asset-categories.store') }}" class="row g-2">@csrf
            <div class="col-8"><input class="form-control" name="name" placeholder="الاسم" required></div>
            <div class="col-4"><input class="form-control num" name="rate" placeholder="%" inputmode="decimal" required></div>
            <div class="col-12"><select class="form-select" name="asset_account_id"><option value="">إنشاء حساب أصل جديد</option>@foreach ($groupAccounts as $a)<option value="{{ $a->id }}">{{ $a->code }} — {{ $a->name }}</option>@endforeach</select></div>
            <div class="col-12"><button class="btn btn-brand w-100">إضافة</button></div>
            <div class="form-text">يُنشأ حساب «مجمع إهلاك» خاص بالتصنيف تحت الأصول الثابتة، ويظهر مطروحاً من الأصول في الميزانية.</div>
        </form>
    </div>
</div>
</div>
@endsection
