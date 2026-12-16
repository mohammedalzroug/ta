@extends('layouts.app')
@section('title', $account->exists ? 'تعديل حساب' : 'حساب جديد')
@section('content')
<x-page-header :title="$account->exists ? 'تعديل الحساب: '.$account->fullName() : 'حساب جديد'" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ $account->exists ? route('accounts.update', $account) : route('accounts.store') }}">
    @csrf @if ($account->exists) @method('PUT') @endif
    <div class="row g-3">
        @if ($account->exists)
            <div class="col-12">
                <div class="small text-muted">الرقم: <b class="num">{{ $account->code }}</b> — النوع: {{ $account->typeLabel() }} — تحت: {{ $account->parent?->fullName() ?? 'رئيسي' }}
                    @if ($account->is_system)<span class="badge text-bg-info">حساب أساسي</span>@endif</div>
            </div>
        @else
            <div class="col-12"><label class="form-label">تحت الحساب</label>
                <select class="form-select" name="parent_id" required>
                    <option value="">— اختر —</option>
                    @foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('parent_id', $account->parent_id) == $g->id)>{{ str_repeat('— ', $g->level - 1) }}{{ $g->fullName() }}</option>@endforeach
                </select></div>
            <div class="col-5"><label class="form-label">رقم الحساب</label><input class="form-control num" name="code" value="{{ old('code') }}" placeholder="تلقائي"></div>
        @endif
        <div class="{{ $account->exists ? 'col-12' : 'col-7' }}"><label class="form-label">اسم الحساب</label><input class="form-control" name="name" value="{{ old('name', $account->name) }}" required></div>
        <div class="col-6"><label class="form-label">العملة</label>
            <select class="form-select" name="currency_code">
                <option value="">دينار ليبي</option>
                <option value="USD" @selected(old('currency_code', $account->currency_code) === 'USD')>دولار أمريكي</option>
            </select></div>
        @unless ($account->exists)
            <div class="col-6"><label class="form-label">الفرع (اختياري)</label>
                <select class="form-select" name="branch_id"><option value="">—</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach
                </select></div>
        @endunless
        <div class="col-12"><label class="form-label">وصف</label><input class="form-control" name="description" value="{{ old('description', $account->description) }}"></div>
        <div class="col-12">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_group" value="1" id="grp" @checked(old('is_group', $account->is_group))><label class="form-check-label" for="grp">حساب تجميعي (تحته حسابات فرعية ولا يُرحّل عليه مباشرة)</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="allow_manual" value="1" id="man" @checked(old('allow_manual', $account->allow_manual)) @disabled($account->is_system)><label class="form-check-label" for="man">يقبل القيود اليدوية</label></div>
            @if ($account->exists)
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $account->is_active))><label class="form-check-label" for="act">نشط</label></div>
            @endif
        </div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('accounts.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
@if ($account->exists && ! $account->is_system)
    <form method="POST" action="{{ route('accounts.destroy', $account) }}" class="mt-3 border-top pt-3" onsubmit="return confirm('حذف الحساب {{ $account->code }} نهائياً؟')">
        @csrf @method('DELETE')
        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> حذف الحساب</button>
        <span class="small text-muted">يُسمح فقط إذا لم تكن عليه حركات ولا حسابات فرعية.</span>
    </form>
@endif
</div>
@endsection
