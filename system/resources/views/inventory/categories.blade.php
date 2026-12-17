@extends('layouts.app')
@section('title', 'أقسام الأصناف')
@section('content')
<x-page-header title="أقسام الأصناف" />
<div class="card p-3 mb-3" style="max-width:720px">
    <form method="POST" action="{{ route('categories.store') }}" class="row g-2">
        @csrf
        <div class="col-7 col-md-7"><input class="form-control" name="name" placeholder="اسم القسم، مثل: شواحن" required></div>
        <div class="col-2 col-md-2"><input class="form-control num" name="sort" inputmode="numeric" placeholder="ترتيب"></div>
        <div class="col-3 col-md-3"><button class="btn btn-brand w-100"><i class="bi bi-plus-lg"></i> إضافة</button></div>
    </form>
</div>
<div class="card" style="max-width:720px">
    <div class="list-group list-group-flush">
        @forelse ($categories as $c)
            <form method="POST" action="{{ route('categories.update', $c) }}" class="list-group-item">
                @csrf @method('PUT')
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5"><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required></div>
                    <div class="col-3 col-md-2"><input class="form-control form-control-sm num" name="sort" value="{{ $c->sort }}" title="الترتيب"></div>
                    <div class="col-5 col-md-3 small">
                        <a href="{{ route('items.index', ['category_id' => $c->id]) }}">{{ $c->items_count }} صنف</a>
                        <div class="form-check form-switch d-inline-block ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($c->is_active)><label class="form-check-label">نشط</label></div>
                    </div>
                    <div class="col-4 col-md-2"><button class="btn btn-sm btn-outline-secondary w-100">حفظ</button></div>
                </div>
            </form>
        @empty
            <div class="list-group-item text-muted">لا توجد أقسام بعد.</div>
        @endforelse
    </div>
</div>
@endsection
