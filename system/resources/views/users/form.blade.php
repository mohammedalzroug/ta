@extends('layouts.app')
@section('title', $user->exists ? 'تعديل مستخدم' : 'مستخدم جديد')
@section('content')
<x-page-header :title="$user->exists ? 'تعديل المستخدم: '.$user->name : 'مستخدم جديد'" />
<div class="card p-3" style="max-width:640px">
<form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
    @csrf @if ($user->exists) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-12 col-md-6"><label class="form-label">الاسم</label><input class="form-control" name="name" value="{{ old('name', $user->name) }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label">اسم الدخول (بالإنجليزي)</label><input class="form-control" name="username" dir="ltr" autocapitalize="none" value="{{ old('username', $user->username) }}" required></div>
        <div class="col-12 col-md-6"><label class="form-label">الهاتف</label><input class="form-control" name="phone" inputmode="tel" value="{{ old('phone', $user->phone) }}"></div>
        <div class="col-12 col-md-6"><label class="form-label">كلمة المرور @if($user->exists)<span class="text-muted fw-normal">(اتركها فارغة إن لم تتغير)</span>@endif</label><input class="form-control" type="password" name="password" autocomplete="new-password" @required(! $user->exists)></div>
        <div class="col-12 col-md-6"><label class="form-label">الدور</label>
            <select class="form-select" name="role_id" required>
                @foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id', $user->role_id) == $r->id)>{{ $r->name }}</option>@endforeach
            </select></div>
        <div class="col-12 col-md-6"><label class="form-label">الفرع</label>
            <select class="form-select" name="branch_id">
                <option value="">كل الفروع</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $user->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach
            </select>
            <div class="form-text">المستخدم المرتبط بفرع يرى بيانات فرعه فقط، إلا إذا كان دوره يملك صلاحية "رؤية كل الفروع".</div></div>
        <div class="col-12"><label class="form-label">خزينة المستخدم (للكاشير وموظف المبيعات)</label>
            <select class="form-select" name="cash_box">
                <option value="">بدون — تُنشأ باسمه تلقائياً عند أول بيع</option>
                @if (! $user->cash_account_id)<option value="new" @selected(old('cash_box') === 'new')>إنشاء خزينة جديدة باسمه الآن</option>@endif
                @foreach ($boxes as $b)<option value="{{ $b->id }}" @selected(old('cash_box', $user->cash_account_id) == $b->id)>{{ $b->code }} — {{ $b->name }}</option>@endforeach
            </select>
            <div class="form-text">مبيعاته النقدية تدخل هذه الخزينة، وعند إقفال ورديته يُرحَّل النقد إلى «خزينة الإيرادات». لكل مستخدم خزينة مستقلة؛ يمكن إنشاؤها من دليل الحسابات تحت «الصندوق — دينار».</div></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $user->is_active))><label class="form-check-label" for="act">الحساب نشط</label></div></div>
    </div>
    <div class="mt-3 d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('users.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
</div>
@endsection
