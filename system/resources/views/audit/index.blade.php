@extends('layouts.app')
@section('title', 'سجل العمليات')
@section('content')
<x-page-header title="سجل العمليات" />
<form class="card p-2 mb-2">
    <div class="row g-2">
        <div class="col-5 col-md-3"><select class="form-select form-select-sm" name="user_id"><option value="">كل المستخدمين</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-5 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="بحث في الوصف"></div>
        <div class="col-2 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-sm mb-0 align-middle">
    <thead><tr><th>الوقت</th><th>المستخدم</th><th>العملية</th><th class="d-none d-md-table-cell">IP</th></tr></thead>
    <tbody>
    @foreach ($logs as $log)
        <tr>
            <td class="num small">{{ $log->created_at->format('Y-m-d H:i') }}</td>
            <td>{{ $log->user?->name ?? 'النظام' }}@if ($log->branch)<div class="small text-muted">{{ $log->branch->name }}</div>@endif</td>
            <td>{{ $log->description }}</td>
            <td class="d-none d-md-table-cell small num">{{ $log->ip }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $logs->links() }}</div>
@endsection
