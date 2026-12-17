<form class="row g-2 align-items-end no-print" action="{{ $action }}">
    @isset($item)@if ($item)<input type="hidden" name="item_id" value="{{ $item->id }}">@endif @endisset
    <div class="col-6 col-md-2"><label class="small text-muted">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $f['from'] }}"></div>
    <div class="col-6 col-md-2"><label class="small text-muted">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $f['to'] }}"></div>
    <div class="col-6 col-md-3"><label class="small text-muted">المستودع</label>
        <select class="form-select form-select-sm" name="warehouse_id"><option value="">كل المستودعات</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected($f['warehouse_id'] == $w->id)>{{ $w->name }}</option>@endforeach</select></div>
    @can('inventory.costs')
        <div class="col-6 col-md-3"><label class="small text-muted">التقييم</label>
            <select class="form-select form-select-sm" name="method">@foreach (\App\Models\FiscalYear::METHODS as $k => $v)<option value="{{ $k }}" @selected($f['method'] === $k)>{{ $v }}{{ $k === $f['official'] ? ' ✓' : '' }}</option>@endforeach</select></div>
    @endcan
    <div class="col-12 col-md-2"><button class="btn btn-sm btn-brand w-100"><i class="bi bi-search"></i> عرض</button></div>
</form>
