@extends('layouts.app')
@section('title', 'دفتر اليومية')
@section('content')
<x-page-header title="دفتر اليومية">
    @can('journal.create')<a href="{{ route('journal.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> قيد جديد</a>@endcan
</x-page-header>
<form class="card p-2 mb-2 no-print">
    <div class="row g-2">
        <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="from" value="{{ $f['from'] ?? '' }}" title="من"></div>
        <div class="col-6 col-md-2"><input type="date" class="form-control form-control-sm" name="to" value="{{ $f['to'] ?? '' }}" title="إلى"></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="branch_id"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(($f['branch_id'] ?? '') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select class="form-select form-select-sm" name="source"><option value="">كل الأنواع</option>@foreach (\App\Models\JournalEntry::SOURCES as $k => $v)<option value="{{ $k }}" @selected(($f['source'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-8 col-md-3"><input class="form-control form-control-sm" name="q" value="{{ $f['q'] ?? '' }}" placeholder="رقم القيد أو البيان أو المرجع"></div>
        <div class="col-4 col-md-1"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card"><div class="table-responsive">
<table class="table table-hover table-sm mb-0 align-middle">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>البيان</th><th class="d-none d-md-table-cell">الفرع</th><th class="d-none d-md-table-cell">النوع</th><th class="num">المبلغ</th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr onclick="location='{{ route('journal.show', $e) }}'" style="cursor:pointer" class="{{ $e->isReversed() ? 'text-decoration-line-through text-muted' : '' }}">
            <td class="num"><a href="{{ route('journal.show', $e) }}">{{ $e->number }}</a></td>
            <td class="num">{{ $e->entry_date->format('Y-m-d') }}</td>
            <td>{{ \Illuminate\Support\Str::limit($e->description, 60) }}</td>
            <td class="d-none d-md-table-cell">{{ $e->branch?->name }}</td>
            <td class="d-none d-md-table-cell"><span class="badge text-bg-light border">{{ $e->sourceLabel() }}</span></td>
            <td class="num">{{ amount($e->total) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">لا توجد قيود</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>
<div class="mt-2">{{ $entries->links() }}</div>
@endsection
