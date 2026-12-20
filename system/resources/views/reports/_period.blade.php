{{-- أزرار الفترة الجاهزة + من/إلى. المتغيرات: $from, $to, $preset --}}
<div class="col-12 d-flex flex-wrap gap-1 no-print">
    @foreach (\App\Support\Period::PRESETS as $k => $label)
        <a href="{{ request()->fullUrlWithQuery(['period' => $k, 'from' => null, 'to' => null, 'page' => null]) }}" class="btn btn-sm {{ $preset === $k ? 'btn-brand' : 'btn-outline-secondary' }}">{{ $label }}</a>
    @endforeach
</div>
<div class="col-6 col-md-2"><label class="small text-muted">من</label><input type="date" class="form-control form-control-sm" name="from" value="{{ $from }}" onchange="this.form.period && (this.form.period.value = '')"></div>
<div class="col-6 col-md-2"><label class="small text-muted">إلى</label><input type="date" class="form-control form-control-sm" name="to" value="{{ $to }}" onchange="this.form.period && (this.form.period.value = '')"></div>
<input type="hidden" name="period" value="{{ $preset }}">
