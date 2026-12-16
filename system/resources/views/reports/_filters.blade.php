<div class="col-6 col-md-2"><label class="form-label">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $from }}"></div>
<div class="col-6 col-md-2"><label class="form-label">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}"></div>
<div class="col-6 col-md-2"><label class="form-label">الفرع</label>
    <select class="form-select form-select-sm" name="branch_id">
        @if (auth()->user()->canAccessAllBranches())<option value="">كل الفروع</option>@endif
        @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach
    </select></div>
