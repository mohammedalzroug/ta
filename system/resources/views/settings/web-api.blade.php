@extends('layouts.app')
@section('title', 'الربط مع الموقع الإلكتروني')
@section('content')
@php
    $on = setting('web_api_enabled', '0') === '1';
    $mode = old('web_api_qty_mode', setting('web_api_qty_mode', 'status'));
    $widget = asset('widget/raseen-stock.js');
@endphp
<x-page-header title="الربط مع الموقع الإلكتروني">
    <span class="badge fs-6 {{ $on ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $on ? 'مفعّل' : 'غير مفعّل' }}</span>
</x-page-header>
<div class="alert alert-info small">
    يعرض موقعك أسعار الأصناف وتوفرها مباشرة من المنظومة (قراءة فقط): لا تُرسل التكلفة ولا الأرباح ولا بيانات العملاء، ولا يستطيع الموقع تعديل أي شيء.
    الأصناف غير النشطة أو التي ألغيت فيها «يظهر في الموقع الإلكتروني» لا تظهر.
</div>
<div class="row g-3">
<div class="col-12 col-xl-6">
    <div class="card p-3">
        <div class="fw-bold mb-2">الإعدادات</div>
        <form method="POST" action="{{ route('web-api.update') }}">
            @csrf @method('PUT')
            <div class="row g-3">
                <div class="col-12">
                    <input type="hidden" name="web_api_enabled" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="web_api_enabled" value="1" id="api_on" @checked(old('web_api_enabled', $on ? '1' : '0') == '1')>
                        <label class="form-check-label fw-semibold" for="api_on">تفعيل الربط مع الموقع</label></div></div>
                <div class="col-12"><label class="form-label">ما يظهر للزبون عن الكمية</label>
                    <div class="form-check"><input class="form-check-input" type="radio" name="web_api_qty_mode" value="status" id="m1" @checked($mode === 'status')><label class="form-check-label" for="m1">الحالة فقط: متوفر / كمية محدودة / غير متوفر <span class="text-muted">(مستحسن)</span></label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="web_api_qty_mode" value="qty" id="m2" @checked($mode === 'qty')><label class="form-check-label" for="m2">الحالة مع العدد الفعلي</label></div></div>
                <div class="col-6"><label class="form-label">«كمية محدودة» إذا كان الرصيد</label>
                    <div class="input-group"><span class="input-group-text">≤</span><input class="form-control num" name="web_api_low" value="{{ old('web_api_low', setting('web_api_low', '3')) }}" inputmode="numeric" required><span class="input-group-text">قطع</span></div></div>
                <div class="col-12"><label class="form-label">الفروع التي يُحسب رصيدها</label>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($branches as $b)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="branches[]" value="{{ $b->id }}" id="br{{ $b->id }}" @checked(in_array($b->id, old('branches', $selected)))><label class="form-check-label" for="br{{ $b->id }}">{{ $b->name }}</label></div>
                        @endforeach
                    </div>
                    <div class="form-text">بدون اختيار = كل الفروع.</div></div>
                <div class="col-12">
                    <input type="hidden" name="web_api_by_branch" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="web_api_by_branch" value="1" id="bybr" @checked(old('web_api_by_branch', setting('web_api_by_branch', '0')) == '1')><label class="form-check-label" for="bybr">إظهار التوفر لكل فرع (أين يجد الزبون الصنف)</label></div>
                    <input type="hidden" name="web_api_usd" value="0">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="web_api_usd" value="1" id="usd" @checked(old('web_api_usd', setting('web_api_usd', '0')) == '1')><label class="form-check-label" for="usd">إرسال السعر بالدولار أيضاً (بسعر الصرف اليوم)</label></div></div>
                <div class="col-12"><label class="form-label">عناوين المواقع المسموح لها (للعرض من المتصفح)</label>
                    <input class="form-control num" name="web_api_origins" value="{{ old('web_api_origins', str_replace(',', ', ', setting('web_api_origins', ''))) }}" placeholder="https://www.myshop.ly, https://myshop.ly" dir="ltr">
                    <div class="form-text">فارغ = أي موقع يملك المفتاح. يُستحسن كتابة عنوان موقعك فقط.</div>
                    @error('web_api_origins')<div class="text-danger small">{{ $message }}</div>@enderror</div>
            </div>
            <button class="btn btn-brand mt-3"><i class="bi bi-check2"></i> حفظ</button>
        </form>
    </div>

    <div class="card p-3 mt-3">
        <div class="fw-bold mb-2"><i class="bi bi-key"></i> مفتاح الربط</div>
        @if ($key)
            <div class="input-group">
                <input class="form-control num" id="apikey" value="{{ $key }}" readonly dir="ltr">
                <button class="btn btn-outline-secondary" type="button" data-copy="#apikey"><i class="bi bi-clipboard"></i> نسخ</button>
            </div>
            <div class="form-text">أعطه لمبرمج الموقع فقط. إذا تسرّب أنشئ مفتاحاً جديداً فيتوقف القديم فوراً.</div>
        @else
            <div class="text-muted small mb-2">يُنشأ المفتاح تلقائياً عند تفعيل الربط.</div>
        @endif
        <form method="POST" action="{{ route('web-api.key') }}" class="mt-2" onsubmit="return confirm('إنشاء مفتاح جديد؟ سيتوقف المفتاح الحالي في الموقع.')">@csrf
            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-repeat"></i> {{ $key ? 'إنشاء مفتاح جديد' : 'إنشاء مفتاح' }}</button>
        </form>
    </div>
</div>

<div class="col-12 col-xl-6">
    <div class="card p-3">
        <div class="d-flex align-items-center mb-2"><div class="fw-bold">تجربة الربط</div>
            <button class="btn btn-sm btn-outline-primary ms-auto" id="tryApi" @disabled(! $on || ! $key)><i class="bi bi-play"></i> تجربة</button></div>
        <input class="form-control form-control-sm mb-2" id="tryQ" placeholder="ابحث باسم صنف أو كوده (اختياري)">
        <div id="tryOut" class="small text-muted">{{ $on ? 'اضغط «تجربة» لعرض ما يراه الموقع.' : 'فعّل الربط واحفظ أولاً.' }}</div>
    </div>

    <div class="card p-3 mt-3">
        <div class="fw-bold mb-2">لمبرمج الموقع</div>
        <div class="small mb-2">العنوان الأساسي: <code dir="ltr">{{ $api }}</code> — المفتاح في الترويسة <code dir="ltr">X-Api-Key</code> (أو <code dir="ltr">?key=</code>).</div>
        <table class="table table-sm small mb-2" dir="ltr">
            <tr><td><code>GET /items</code></td><td dir="rtl">قائمة الأصناف: <code>q</code> بحث، <code>category</code>، <code>in_stock=1</code>، <code>sort=name|price|price_desc|newest</code>، <code>per_page</code> حتى 100، <code>page</code></td></tr>
            <tr><td><code>GET /items/{code}</code></td><td dir="rtl">صنف واحد بالكود أو الباركود</td></tr>
            <tr><td><code>GET /categories</code></td><td dir="rtl">الأقسام التي فيها أصناف ظاهرة</td></tr>
        </table>
        <div class="small fw-semibold mb-1">أسهل طريقة: صندوق بحث جاهز يُلصق في أي صفحة من الموقع</div>
        <textarea class="form-control form-control-sm num mb-1" id="embed" rows="4" readonly dir="ltr">&lt;div id="raseen-stock"&gt;&lt;/div&gt;
&lt;script src="{{ $widget }}" data-api="{{ $api }}" data-key="{{ $key ?: 'المفتاح' }}" data-target="raseen-stock" defer&gt;&lt;/script&gt;</textarea>
        <button class="btn btn-sm btn-outline-secondary mb-3" type="button" data-copy="#embed"><i class="bi bi-clipboard"></i> نسخ الكود</button>
        <div class="small fw-semibold mb-1">من خادم الموقع (PHP) — المفتاح لا يظهر للزوار</div>
        <pre class="bg-light border rounded p-2 small mb-0" dir="ltr">$ctx = stream_context_create(['http' => ['header' => "X-Api-Key: {{ $key ?: 'KEY' }}\r\n"]]);
$res = json_decode(file_get_contents('{{ $api }}/items?q=' . urlencode($q), false, $ctx), true);
foreach ($res['data'] as $item) {
    echo $item['name'], ' — ', $item['price']['lyd'], ' د.ل — ', $item['availability']['label'];
}</pre>
        <div class="form-text">ملاحظة: الموقع على الإنترنت يحتاج أن يصل إلى المنظومة: ارفع المنظومة على خادم، أو افتح لها رابطاً آمناً من جهاز المحل (مثل Cloudflare Tunnel). على الشبكة المحلية فقط لا يصلها الموقع.</div>
    </div>
</div>
</div>
@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
        const el = document.querySelector(b.dataset.copy); el.select();
        try { await navigator.clipboard.writeText(el.value); } catch (e) { document.execCommand('copy'); }
        b.innerHTML = '<i class="bi bi-check2"></i> تم النسخ';
    }));
    const btn = document.getElementById('tryApi'), out = document.getElementById('tryOut');
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    btn?.addEventListener('click', async () => {
        out.textContent = '...';
        const q = document.getElementById('tryQ').value.trim();
        try {
            const r = await fetch(@json($api) + '/items?per_page=8' + (q ? '&q=' + encodeURIComponent(q) : ''), {headers: {'X-Api-Key': @json($key), 'Accept': 'application/json'}});
            const j = await r.json();
            if (!r.ok) { out.innerHTML = '<span class="text-danger">' + esc(j.message || r.status) + '</span>'; return; }
            const cls = {in_stock: 'success', low_stock: 'warning', out_of_stock: 'secondary'};
            out.innerHTML = `<div class="mb-1 text-body">عدد الأصناف الظاهرة: <b class="num">${j.meta.total}</b></div><table class="table table-sm mb-1"><tbody>` + j.data.map(i =>
                `<tr><td>${esc(i.name)} <span class="text-muted">${esc(i.code)}</span></td><td class="num">${esc(i.price.lyd)}${i.price.usd ? ' · $' + esc(i.price.usd) : ''}</td>
                <td><span class="badge text-bg-${cls[i.availability.status]}">${esc(i.availability.label)}${i.availability.qty !== undefined ? ' (' + i.availability.qty + ')' : ''}</span>
                ${(i.branches || []).map(b => `<div class="small text-muted">${esc(b.branch)}: ${esc(b.label)}</div>`).join('')}</td></tr>`).join('') + '</tbody></table>'
                + `<details><summary class="small">الاستجابة كما يستلمها الموقع (JSON)</summary><pre class="small bg-light p-2 border rounded" dir="ltr" style="max-height:260px">${esc(JSON.stringify(j.data[0] ?? {}, null, 2))}</pre></details>`;
        } catch (e) { out.innerHTML = '<span class="text-danger">تعذّر الاتصال: ' + esc(e.message) + '</span>'; }
    });
})();
</script>
@endpush
@endsection
