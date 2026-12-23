@props(['model'])
@php
    $u = auth()->user();
    $type = \App\Models\Attachment::typeOf($model);
    $canView = $type && \App\Http\Controllers\AttachmentController::canView($u, $model);
    $canUp = $canView && \App\Http\Controllers\AttachmentController::canUpload($u, $model);
    $files = $canView ? $model->attachments()->with('uploader')->get() : collect();
    $box = 'att'.$type.$model->getKey();
@endphp
@if ($canView && ($canUp || $files->isNotEmpty()))
<div class="card mb-3 d-print-none" id="{{ $box }}">
    <div class="card-header bg-white d-flex align-items-center gap-2">
        <span class="fw-semibold"><i class="bi bi-paperclip"></i> المرفقات</span><span class="badge text-bg-light border num">{{ $files->count() }}</span>
        @if ($canUp && $files->count() < \App\Models\Attachment::MAX_PER_DOCUMENT)
        <label class="btn btn-sm btn-outline-primary ms-auto mb-0"><i class="bi bi-camera"></i> إرفاق صورة / PDF
            <input type="file" class="d-none att-input" accept="image/*,application/pdf" multiple
                data-url="{{ route('attachments.store', [$type, $model->getKey()]) }}"></label>
        @endif
    </div>
    <div class="card-body py-2">
        <div class="small text-muted att-status"></div>
        @if ($files->isEmpty())
            <div class="small text-muted">لا توجد مرفقات. صوّر الفاتورة أو الإيصال بالهاتف وأرفقه هنا (تُضغط الصورة تلقائياً).</div>
        @else
        <div class="d-flex flex-wrap gap-2">
            @foreach ($files as $f)
            <div class="border rounded p-1 text-center" style="width:120px">
                <a href="{{ route('attachments.show', $f) }}" target="_blank" title="{{ $f->original_name }}">
                    @if ($f->isImage())<img src="{{ route('attachments.show', $f) }}" loading="lazy" alt="" style="width:110px;height:110px;object-fit:cover" class="rounded">
                    @else<div class="d-flex align-items-center justify-content-center bg-light rounded" style="width:110px;height:110px"><i class="bi bi-file-earmark-pdf fs-1 text-danger"></i></div>@endif
                </a>
                <div class="small text-truncate" title="{{ $f->original_name }}">{{ $f->original_name ?: 'مرفق' }}</div>
                <div class="text-muted" style="font-size:.7rem">{{ $f->sizeLabel() }} · {{ $f->uploader?->name }}</div>
                <div class="d-flex justify-content-center gap-1">
                    <a class="btn btn-sm btn-light py-0" href="{{ route('attachments.show', [$f, 'download' => 1]) }}" title="تنزيل"><i class="bi bi-download"></i></a>
                    @if (\App\Http\Controllers\AttachmentController::canDelete($u, $f))
                    <form method="POST" action="{{ route('attachments.destroy', $f) }}" onsubmit="return confirm('حذف هذا المرفق؟')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-light py-0 text-danger" title="حذف"><i class="bi bi-trash"></i></button></form>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@once
@push('scripts')
<script>
// ضغط الصور في المتصفح قبل الرفع: أقصى بُعد 1600 بكسل، JPEG بجودة 0.8 (صورة الهاتف 4 ميجا تصبح نحو 250 كيلوبايت)
(() => {
    const MAX = 1600;
    async function shrink(file) {
        if (!file.type.startsWith('image/') || file.type === 'image/gif') return file;
        try {
            const bmp = await createImageBitmap(file, {imageOrientation: 'from-image'});
            const k = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
            if (k === 1 && file.size < 700 * 1024) return file;
            const c = document.createElement('canvas');
            c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
            const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(bmp, 0, 0, c.width, c.height);
            const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.8));
            return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', {type: 'image/jpeg'}) : file;
        } catch (e) { return file; }
    }
    document.querySelectorAll('.att-input').forEach(inp => inp.addEventListener('change', async () => {
        if (!inp.files.length) return;
        const st = inp.closest('.card').querySelector('.att-status');
        st.className = 'small text-muted att-status'; st.textContent = 'جارٍ تجهيز الصور ورفعها...';
        const fd = new FormData();
        for (const f of inp.files) fd.append('files[]', await shrink(f));
        try {
            const r = await fetch(inp.dataset.url, {method: 'POST', body: fd, headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())}});
            const d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(d.message || Object.values(d.errors || {}).flat().join(' — ') || 'تعذر الرفع');
            location.reload();
        } catch (e) { st.className = 'small text-danger att-status'; st.textContent = e.message; inp.value = ''; }
    }));
})();
</script>
@endpush
@endonce
@endif
