@extends('layouts.app')
@section('title', $warehouse->exists ? 'تعديل مستودع' : 'مستودع جديد')
@section('content')
<x-page-header :title="$warehouse->exists ? 'تعديل المستودع: '.$warehouse->name : 'مستودع جديد'" />
<div class="card p-3" style="max-width:560px">
<form method="POST" action="{{ $warehouse->exists ? route('warehouses.update', $warehouse) : route('warehouses.store') }}">
    @csrf @if ($warehouse->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-4"><label class="form-label">الرمز</label><input class="form-control" name="code" value="{{ old('code', $warehouse->code) }}" required></div>
        <div class="col-8"><label class="form-label">الاسم</label><input class="form-control" name="name" value="{{ old('name', $warehouse->name) }}" required></div>
        <div class="col-12"><label class="form-label">الفرع</label>
            <select class="form-select" name="branch_id" required>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $warehouse->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach
            </select></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $warehouse->is_active))><label class="form-check-label" for="act">نشط</label></div></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('warehouses.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
