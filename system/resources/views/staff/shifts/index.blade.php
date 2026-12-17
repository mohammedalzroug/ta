@extends('layouts.app')
@section('title', 'الورديات')
@section('content')
<x-page-header :title="$all ? 'الورديات' : 'وردياتي'">@can('shifts.close')<a href="{{ route('shifts.current') }}" class="btn btn-brand"><i class="bi bi-door-closed"></i> ورديتي الحالية</a>@endcan</x-page-header>
<form class="card p-2 mb-2"><div class="row g-2">
    <div class="col-8 col-md-3"><select class="form-select form-select-sm" name="status"><option value="">كل الحالات</option><option value="open" @selected(request('status') === 'open')>مفتوحة</option><option value="closed" @selected(request('status') === 'closed')>مقفلة</option></select></div>
    <div class="col-4 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</div></form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الوردية</th><th>الموظف</th><th class="d-none d-md-table-cell">الفتح</th><th class="d-none d-md-table-cell">الإقفال</th><th class="num">المتوقع</th><th class="num">الفعلي</th><th class="num">الفرق</th></tr></thead>
    <tbody>
    @forelse ($shifts as $s)
        <tr onclick="location='{{ route('shifts.show', $s) }}'" style="cursor:pointer">
            <td><a href="{{ route('shifts.show', $s) }}" class="num">{{ $s->number }}</a> @if ($s->isOpen())<span class="badge text-bg-success">مفتوحة</span>@endif<div class="small text-muted">{{ $s->branch->name }} · {{ $s->cashAccount->name }}</div></td>
            <td>{{ $s->user->name }}</td>
            <td class="num small d-none d-md-table-cell">{{ $s->opened_at->format('Y-m-d H:i') }}</td>
            <td class="num small d-none d-md-table-cell">{{ $s->closed_at?->format('Y-m-d H:i') }}</td>
            <td class="num">{{ $s->isOpen() ? '' : amount($s->expected_cash) }}</td>
            <td class="num">{{ $s->isOpen() ? '' : amount($s->counted_cash) }}</td>
            <td class="num fw-semibold {{ (float) $s->difference < 0 ? 'text-danger' : ((float) $s->difference > 0 ? 'text-success' : '') }}">{{ $s->isOpen() ? '' : amount($s->difference) }}</td>
        </tr>
    @empty<tr><td colspan="7" class="text-center text-muted py-4">لا توجد ورديات</td></tr>@endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $shifts->links() }}</div>
@endsection
