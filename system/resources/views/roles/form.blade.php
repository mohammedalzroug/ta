@extends('layouts.app')
@section('title', 'صلاحيات الدور')
@section('content')
<x-page-header :title="$role->exists ? 'صلاحيات: '.$role->name : 'دور جديد'" />
<form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" style="max-width:720px">
    @csrf @if ($role->exists) @method('PUT') @endif
    <div class="card p-3 mb-3">
        <label class="form-label">اسم الدور</label>
        <input class="form-control" name="name" value="{{ old('name', $role->name) }}" required>
    </div>
    @foreach ($groups as $group => $perms)
        <div class="card p-3 mb-3">
            <div class="fw-bold mb-2">{{ $group }}</div>
            @foreach ($perms as $p)
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $p->id }}" id="p{{ $p->id }}" @checked(in_array($p->id, old('permissions', $selected)))>
                    <label class="form-check-label" for="p{{ $p->id }}">{{ $p->name }}</label>
                </div>
            @endforeach
        </div>
    @endforeach
    <div class="d-flex gap-2"><button class="btn btn-brand">حفظ</button><a href="{{ route('roles.index') }}" class="btn btn-light">إلغاء</a></div>
</form>
@endsection
