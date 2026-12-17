@extends('layouts.app')
@section('title', 'المستخدمون')
@section('content')
<x-page-header title="المستخدمون">
    <a href="{{ route('users.create') }}" class="btn btn-brand"><i class="bi bi-person-plus"></i> مستخدم جديد</a>
</x-page-header>
<div class="card"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
    <thead><tr><th>الاسم</th><th>اسم الدخول</th><th>الدور</th><th>الفرع</th><th class="d-none d-md-table-cell">الخزينة</th><th class="d-none d-md-table-cell">آخر دخول</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $u)
        <tr>
            <td class="fw-semibold">{{ $u->name }}</td><td class="num">{{ $u->username }}</td>
            <td>{{ $u->role?->name }}</td><td>{{ $u->branch?->name ?? 'كل الفروع' }}</td><td class="d-none d-md-table-cell small">{{ $u->cashAccount?->name ?? '—' }}</td>
            <td class="d-none d-md-table-cell small num">{{ $u->last_login_at?->format('Y-m-d H:i') }}</td>
            <td>{!! $u->is_active ? '<span class="badge text-bg-success">نشط</span>' : '<span class="badge text-bg-secondary">موقوف</span>' !!}</td>
            <td><a href="{{ route('users.edit', $u) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
@endsection
