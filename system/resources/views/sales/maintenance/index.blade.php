@extends('layouts.app')
@section('title', 'الصيانة والسوفت وير')
@section('content')
@php $type = request('type'); @endphp
<x-page-header title="أجهزة الصيانة والسوفت وير">
    @can('maintenance.receive')<a href="{{ route('maintenance.create', $type ? ['type' => $type] : []) }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> استلام جهاز</a>@endcan
</x-page-header>
<ul class="nav nav-pills mb-2">
    <li class="nav-item"><a class="nav-link {{ ! $type ? 'active' : '' }}" href="{{ route('maintenance.index', request()->except('type', 'page')) }}">الكل <span class="badge text-bg-light num">{{ $typeCounts->sum() }}</span></a></li>
    @foreach (\App\Models\MaintenanceJob::TYPES as $k => [$l, $icon])
        <li class="nav-item"><a class="nav-link {{ $type === $k ? 'active' : '' }}" href="{{ route('maintenance.index', ['type' => $k] + request()->except('type', 'page')) }}"><i class="bi {{ $icon }}"></i> {{ $l }} <span class="badge text-bg-light num">{{ $typeCounts[$k] ?? 0 }}</span></a></li>
    @endforeach
</ul>
<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Models\MaintenanceJob::WORK_STATUSES as $st)
        <a href="{{ route('maintenance.index', ['status' => $st, 'type' => $type]) }}" class="btn btn-sm btn-outline-{{ \App\Models\MaintenanceJob::STATUSES[$st][1] }} {{ request('status') === $st ? 'active' : '' }}">
            {{ \App\Models\MaintenanceJob::STATUSES[$st][0] }} <span class="badge text-bg-light num">{{ $counts[$st] ?? 0 }}</span></a>
    @endforeach
    @if ($me?->is_technician)<a href="{{ route('maintenance.index', ['mine' => 1, 'type' => $type]) }}" class="btn btn-sm btn-outline-dark {{ request('mine') ? 'active' : '' }}">أجهزتي</a>@endif
</div>
<form class="card p-2 mb-2">@if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif<div class="row g-2">
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="status">
        <option value="active" @selected(request('status', 'active') === 'active')>قيد العمل (كل الحالات المفتوحة)</option>
        @foreach (\App\Models\MaintenanceJob::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
        <option value="all" @selected(request('status') === 'all')>الكل</option></select></div>
    <div class="col-6 col-md-3"><select class="form-select form-select-sm" name="technician"><option value="">كل الفنيين</option>
        @foreach ($technicians as $t)<option value="{{ $t->id }}" @selected(request('technician') == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
    <div class="col-8 col-md-4"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="الرقم، الزبون، الهاتف، الجهاز، IMEI"></div>
    <div class="col-4 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
</div></form>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>النوع</th><th>الزبون</th><th>الجهاز</th><th class="d-none d-md-table-cell">الفني</th><th>الحالة</th><th class="d-none d-md-table-cell">الاستلام</th></tr></thead>
    <tbody>
    @forelse ($jobs as $j)
        <tr onclick="location='{{ route('maintenance.show', $j) }}'" style="cursor:pointer">
            <td><a href="{{ route('maintenance.show', $j) }}" class="num">{{ $j->number }}</a></td>
            <td><span class="badge {{ $j->job_type === 'software' ? 'text-bg-info' : 'text-bg-secondary' }}"><i class="bi {{ $j->typeIcon() }}"></i> {{ $j->typeLabel() }}</span></td>
            <td>{{ $j->partyName() }}<div class="small text-muted num">{{ $j->partyPhone() }}</div></td>
            <td>{{ $j->device }}<div class="small text-muted text-truncate" style="max-width:220px">{{ $j->problem }}</div></td>
            <td class="d-none d-md-table-cell small">{{ $j->technician?->name ?? '—' }}</td>
            <td><span class="badge text-bg-{{ $j->statusColor() }}">{{ $j->statusLabel() }}</span>
                @if ($j->isActive() && $j->promised_date && $j->promised_date->isPast())<div class="small text-danger">متأخر</div>@endif</td>
            <td class="d-none d-md-table-cell small num">{{ $j->created_at->format('Y-m-d') }}</td>
        </tr>
    @empty<tr><td colspan="7" class="text-center text-muted py-4">لا توجد أجهزة</td></tr>@endforelse
    </tbody>
</table></div></div>
<div class="mt-2">{{ $jobs->links() }}</div>
@endsection
