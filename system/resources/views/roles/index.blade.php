@extends('layouts.app')
@section('title', 'الأدوار والصلاحيات')
@section('content')
<x-page-header title="الأدوار والصلاحيات">
    <a href="{{ route('roles.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> دور جديد</a>
</x-page-header>
<div class="card"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
    <thead><tr><th>الدور</th><th>المستخدمون</th><th>الصلاحيات</th><th></th></tr></thead>
    <tbody>
    @foreach ($roles as $r)
        <tr>
            <td class="fw-semibold">{{ $r->name }}</td><td>{{ $r->users_count }}</td>
            <td>{{ $r->isAdmin() ? 'كل الصلاحيات' : $r->permissions_count }}</td>
            <td>@unless ($r->isAdmin())<a href="{{ route('roles.edit', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i> الصلاحيات</a>@endunless</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2">صلاحيات الكاشير والجملة والفني ستُضاف مع شاشاتها في المراحل القادمة (نقطة البيع، فاتورة الجملة، الصيانة).</p>
@endsection
