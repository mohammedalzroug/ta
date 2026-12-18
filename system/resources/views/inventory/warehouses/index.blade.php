@extends('layouts.app')
@section('title', 'المستودعات')
@section('content')
<x-page-header title="المستودعات">
    @if ($multi)<a href="{{ route('warehouses.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> مستودع جديد</a>@endif
</x-page-header>
@unless ($multi)
    <div class="alert alert-info small py-2">كل فرع له <b>مستودع واحد</b> يُستخدم تلقائياً في البيع والشراء والجرد. لإضافة مخزن ثانٍ داخل نفس الفرع فعّل «السماح بأكثر من مستودع في الفرع» من <a href="{{ route('settings.edit') }}">الإعدادات العامة</a>.</div>
@endunless
@if ($errors->has('multi'))<div class="alert alert-warning small py-2">{{ $errors->first('multi') }}</div>@endif
<div class="card"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
    <thead><tr><th>الرمز</th><th>المستودع</th><th>الفرع</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @foreach ($warehouses as $w)
        <tr>
            <td class="num">{{ $w->code }}</td>
            <td class="fw-semibold">{{ $w->name }} @if ($w->is_default)<span class="badge text-bg-info">افتراضي</span>@endif</td>
            <td>{{ $w->branch->name }}</td>
            <td>{!! $w->is_active ? '<span class="badge text-bg-success">نشط</span>' : '<span class="badge text-bg-secondary">موقوف</span>' !!}</td>
            <td><a href="{{ route('warehouses.edit', $w) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
<p class="small text-muted mt-2">كل فرع له مستودع افتراضي يُنشأ تلقائياً. المستودعات داخل نفس الفرع تشترك في حساب مخزون الفرع، فالنقل بينها لا يولّد قيداً، أما النقل بين فرعين فيولّد قيداً بالتكلفة.</p>
@endsection
