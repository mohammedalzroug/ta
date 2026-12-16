@extends('layouts.app')
@section('title', $branch->exists ? 'تعديل فرع' : 'فرع جديد')
@section('content')
<x-page-header :title="$branch->exists ? 'تعديل الفرع: '.$branch->name : 'فرع جديد'" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ $branch->exists ? route('branches.update', $branch) : route('branches.store') }}">
    @csrf @if ($branch->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-4"><label class="form-label">الرمز</label><input class="form-control" name="code" value="{{ old('code', $branch->code) }}" required maxlength="10"></div>
        <div class="col-8"><label class="form-label">اسم الفرع</label><input class="form-control" name="name" value="{{ old('name', $branch->name) }}" required></div>
        <div class="col-12"><label class="form-label">العنوان</label><input class="form-control" name="address" value="{{ old('address', $branch->address) }}"></div>
        <div class="col-12 col-md-6"><label class="form-label">الهاتف</label><input class="form-control" name="phone" inputmode="tel" value="{{ old('phone', $branch->phone) }}"></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $branch->is_active))><label class="form-check-label" for="act">الفرع نشط</label></div></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('branches.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
