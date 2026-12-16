@extends('layouts.app')
@section('title', 'الفروع')
@section('content')
<x-page-header title="الفروع">
    <a href="{{ route('branches.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> فرع جديد</a>
</x-page-header>
<div class="card"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
    <thead><tr><th>الرمز</th><th>الاسم</th><th class="d-none d-md-table-cell">العنوان</th><th>الهاتف</th><th>المستخدمون</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @foreach ($branches as $b)
        <tr>
            <td>{{ $b->code }}</td><td class="fw-semibold">{{ $b->name }}</td>
            <td class="d-none d-md-table-cell">{{ $b->address }}</td><td class="num">{{ $b->phone }}</td>
            <td>{{ $b->users_count }}</td>
            <td>{!! $b->is_active ? '<span class="badge text-bg-success">نشط</span>' : '<span class="badge text-bg-secondary">موقوف</span>' !!}</td>
            <td><a href="{{ route('branches.edit', $b) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2">عند إضافة فرع تُنشأ له تلقائياً حسابات: الصندوق والمخزون في دليل الحسابات.</p>
@endsection
