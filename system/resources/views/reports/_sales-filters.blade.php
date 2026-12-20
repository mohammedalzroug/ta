{{-- فلاتر تقارير الأصناف: الفترة، الفرع، المستودعات، القسم، نوع البيع --}}
<form class="card p-2 mb-2 no-print"><div class="row g-2 align-items-end">
    @include('reports._period')
    @if ($branches->count() > 1)<div class="col-6 col-md-2"><label class="small text-muted">الفرع</label><select class="form-select form-select-sm" name="branch_id"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($f['branch_id'] == $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
    <div class="col-6 col-md-2"><label class="small text-muted">القسم</label><select class="form-select form-select-sm" name="category_id"><option value="">كل الأقسام</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected($f['category_id'] == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="small text-muted">النوع</label><select class="form-select form-select-sm" name="kind"><option value="">تجزئة وجملة</option>@foreach (\App\Models\SalesInvoice::KINDS as $k => [$l])<option value="{{ $k }}" @selected($f['kind'] === $k)>{{ $l }}</option>@endforeach</select></div>
    @if (! empty($withSearch))<div class="col-12 col-md-3"><label class="small text-muted">صنف</label><input class="form-control form-control-sm" name="q" value="{{ $f['q'] }}" placeholder="اسم أو كود أو باركود"></div>@endif
    @if (! empty($sortOptions))<div class="col-6 col-md-2"><label class="small text-muted">الترتيب</label><select class="form-select form-select-sm" name="sort">@foreach ($sortOptions as $k => $l)<option value="{{ $k }}" @selected($sort === $k)>{{ $l }}</option>@endforeach</select></div>@endif
    @if (! empty($byOptions))<div class="col-6 col-md-2"><label class="small text-muted">حسب</label><select class="form-select form-select-sm" name="by">@foreach ($byOptions as $k => $l)<option value="{{ $k }}" @selected($by === $k)>{{ $l }}</option>@endforeach</select></div>@endif
    <div class="col-12 col-md-auto"><button class="btn btn-sm btn-brand w-100 px-4"><i class="bi bi-funnel"></i> عرض</button></div>
    @if ($warehouses->count() > 1)
        <div class="col-12"><span class="small text-muted me-1">المستودعات:</span>
            @foreach ($warehouses as $w)
                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" name="warehouse_ids[]" value="{{ $w->id }}" id="wh{{ $w->id }}" @checked(in_array($w->id, $f['warehouse_ids'], true))><label class="form-check-label" for="wh{{ $w->id }}">{{ $w->name }} <span class="text-muted">({{ $w->branch->name }})</span></label></div>
            @endforeach
            <span class="small text-muted">— بدون اختيار = كل المستودعات</span>
        </div>
    @endif
</div></form>
<div class="small text-muted mb-2">الفترة: <span class="num">{{ $from }}</span> إلى <span class="num">{{ $to }}</span>@if ($preset) ({{ \App\Support\Period::PRESETS[$preset] }})@endif · القيم بالدينار صافية بعد الخصم، والمرتجعات مطروحة.</div>
