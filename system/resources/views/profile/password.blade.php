@extends('layouts.app')
@section('title', 'تغيير كلمة المرور')
@section('content')
<x-page-header title="تغيير كلمة المرور" />
<div class="card p-3" style="max-width:420px">
<form method="POST" action="{{ route('password.update') }}">
    @csrf @method('PUT')
    <div class="mb-3"><label class="form-label">كلمة المرور الحالية</label><input type="password" class="form-control" name="current_password" required autocomplete="current-password"></div>
    <div class="mb-3"><label class="form-label">كلمة المرور الجديدة</label><input type="password" class="form-control" name="password" required autocomplete="new-password"></div>
    <div class="mb-3"><label class="form-label">تأكيد كلمة المرور الجديدة</label><input type="password" class="form-control" name="password_confirmation" required autocomplete="new-password"></div>
    <button class="btn btn-brand">حفظ</button>
</form>
</div>
@endsection
