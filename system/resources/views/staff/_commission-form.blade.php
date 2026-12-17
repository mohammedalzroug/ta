<div class="mb-2"><label class="form-label small">الاسم</label><input class="form-control form-control-sm" name="name" value="{{ $r?->name }}" required maxlength="100" placeholder="مثال: عمولة الإكسسوارات"></div>
<div class="mb-2"><label class="form-label small">الأقسام</label>
    <select class="form-select form-select-sm" name="category_ids[]" multiple size="4" required>
        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(in_array($c->id, $r?->category_ids ?? []))>{{ $c->name }}</option>@endforeach
    </select></div>
<div class="row g-2">
    <div class="col-6"><label class="form-label small">الهدف اليومي (د.ل)</label><input class="form-control form-control-sm num" name="daily_target" value="{{ $r ? (float) $r->daily_target : '' }}" inputmode="decimal"></div>
    <div class="col-6"><label class="form-label small">النسبة %</label><input class="form-control form-control-sm num" name="rate" value="{{ $r ? (float) $r->rate : '' }}" inputmode="decimal" required></div>
    <div class="col-12"><select class="form-select form-select-sm" name="basis">@foreach (\App\Models\CommissionRule::BASES as $k => $l)<option value="{{ $k }}" @selected(($r?->basis ?? 'all') === $k)>{{ $l }}</option>@endforeach</select></div>
</div>
