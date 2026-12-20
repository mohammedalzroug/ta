@extends('layouts.app')
@section('title', 'الأصناف')
@section('content')
<x-page-header title="الأصناف">
    @can('items.manage')<a href="{{ route('items.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg"></i> صنف جديد</a>@endcan
</x-page-header>
<form class="card p-2 mb-2">
    <div class="row g-2">
        <div class="col-12 col-md-5"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="اسم الصنف أو الكود أو الباركود" autofocus></div>
        <div class="col-5 col-md-3"><select class="form-select form-select-sm" name="category_id"><option value="">كل الأقسام</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-4 col-md-2"><select class="form-select form-select-sm" name="status"><option value="">النشطة</option><option value="inactive" @selected(request('status') === 'inactive')>الموقوفة</option></select></div>
        <div class="col-3 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i></button></div>
    </div>
</form>
<div class="card">
    <div class="list-group list-group-flush">
        @forelse ($items as $i)
            <a href="{{ route('items.show', $i) }}" class="list-group-item list-group-item-action d-flex gap-3 align-items-center">
                @if ($i->imageUrl())
                    <img src="{{ $i->imageUrl() }}" alt="" width="48" height="48" class="rounded object-fit-cover border">
                @else
                    <div class="rounded bg-light border d-flex align-items-center justify-content-center text-muted" style="width:48px;height:48px"><i class="bi bi-box"></i></div>
                @endif
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold text-truncate" data-item-menu="{{ $i->id }}">{{ $i->name }}</div>
                    <div class="small text-muted">{{ $i->code }} · {{ $i->category->name }} @if ($i->barcode)· <span class="num">{{ $i->barcode }}</span>@endif
                        @if ($i->is_spare_part)<span class="badge text-bg-light border">قطعة غيار</span>@endif</div>
                </div>
                <div class="text-end">
                    <div class="num fw-semibold">{{ money($i->sale_price) }}</div>
                    @php $q = (int) $i->stock_qty; @endphp
                    <div class="small {{ $q <= 0 ? 'text-danger' : ($i->min_qty && $q <= $i->min_qty ? 'text-warning' : 'text-muted') }}">الرصيد: <span class="num">{{ $q }}</span></div>
                </div>
            </a>
        @empty
            <div class="list-group-item text-center text-muted py-4">لا توجد أصناف</div>
        @endforelse
    </div>
</div>
<div class="mt-2">{{ $items->links() }}</div>
@endsection
