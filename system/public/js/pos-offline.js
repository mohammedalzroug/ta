/*
 * البيع دون إنترنت في نقطة البيع:
 *  - نسخة من الأصناف والأسعار والأرصدة على الجهاز للبحث عند الانقطاع.
 *  - الفاتورة تُحفظ على الجهاز بمعرّف فريد إذا تعذر الاتصال، وتُرسل تلقائياً عند عودته.
 *  - الخادم لا يكرر فاتورة لها نفس المعرّف، وما يتعذر ترحيله يظهر للمدير في «مبيعات دون إنترنت تحتاج مراجعة».
 */
(() => {
    const cfg = window.POS_OFFLINE_CONFIG;
    if (!cfg) return;
    const QKEY = `pos-queue-${cfg.user}`, DKEY = wh => `pos-data-${cfg.user}-${wh}`;
    const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch (e) { return d; } };
    const write = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { console.warn('storage full', e); } };
    const queueList = () => read(QKEY, []);
    const norm = s => String(s ?? '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
    let busy = false;

    async function online() {
        if (!navigator.onLine) return false;
        try {
            const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), 3000);
            const r = await fetch(cfg.ping + '?t=' + Date.now(), {cache: 'no-store', signal: ctl.signal});
            clearTimeout(t);
            return r.ok;
        } catch (e) { return false; }
    }

    async function loadData(wh) {
        try {
            const r = await fetch(cfg.data + '?warehouse_id=' + encodeURIComponent(wh), {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (!r.ok) return;
            const d = await r.json();
            // خصم ما بيع على الجهاز ولم يُزامن بعد من الأرصدة
            const pending = {};
            queueList().filter(q => String(q.data.warehouse_id) === String(wh)).forEach(q => Object.values(q.data.lines || {}).forEach(l => pending[l.item_id] = (pending[l.item_id] || 0) + (+l.qty || 0)));
            d.items.forEach(i => i.qty -= pending[i.id] || 0);
            write(DKEY(wh), d);
        } catch (e) { /* دون اتصال: تبقى النسخة السابقة */ }
    }

    function search(params, wh) {
        const items = read(DKEY(wh), {items: []}).items;
        if (params.ids) { const ids = String(params.ids).split(',').map(Number); return items.filter(i => ids.includes(i.id)); }
        if (params.category_id) return items.filter(i => String(i.category_id) === String(params.category_id));
        const q = String(params.q || '').trim();
        if (!q) return [];
        const exact = items.find(i => i.barcode === q || i.code === q || (i.barcodes || []).includes(q));
        if (exact) return [exact];
        const n = norm(q);
        return items.filter(i => norm(i.name).includes(n) || norm(i.code).includes(n)).slice(0, 20);
    }

    /** تحويل حقول النموذج (lines[0][qty]...) إلى كائن */
    function formObject(form) {
        const out = {};
        for (const [name, value] of new FormData(form)) {
            if (name === '_token') continue;
            const keys = name.replace(/\]/g, '').split('[');
            let o = out;
            keys.forEach((k, i) => {
                if (i === keys.length - 1) o[k] = value;
                else o = (o[k] ??= {});
            });
        }
        return out;
    }

    function queue(form, total) {
        const data = formObject(form);
        const list = queueList();
        list.push({uuid: data.client_uuid, data, total, saved_at: new Date().toLocaleString('en-GB')});
        write(QKEY, list);
        const key = DKEY(data.warehouse_id), cache = read(key, null);
        if (cache) { Object.values(data.lines || {}).forEach(l => { const it = cache.items.find(i => i.id == l.item_id); if (it) it.qty -= +l.qty || 0; }); write(key, cache); }
        toast(`حُفظت الفاتورة على الجهاز (لا يوجد اتصال). ستُرسل تلقائياً عند عودة الإنترنت.`, 'warning');
        pill(false);
    }

    async function sync(manual = false) {
        const list = queueList();
        if (busy || !list.length) { pill(); return; }
        busy = true;
        try {
            if (!(await online())) { pill(false); if (manual) toast('لا يوجد اتصال بالخادم بعد.', 'warning'); return; }
            const r = await fetch(cfg.sync, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf},
                body: JSON.stringify({invoices: list.slice(0, 50).map(q => ({uuid: q.uuid, data: q.data, saved_at: q.saved_at}))})});
            if (r.status === 419 || r.status === 401) { toast('انتهت الجلسة: سجّل الدخول من جديد لإرسال الفواتير المحفوظة على الجهاز. لن تُحذف.', 'danger'); return; }
            if (!r.ok) { if (manual) toast('تعذرت المزامنة، ستُعاد المحاولة.', 'warning'); return; }
            const res = (await r.json()).results || [];
            const done = new Set(res.map(x => x.uuid));
            write(QKEY, queueList().filter(q => !done.has(q.uuid)));
            const ok = res.filter(x => x.status === 'ok'), bad = res.filter(x => x.status !== 'ok');
            if (ok.length) toast(`تمت مزامنة ${ok.length} فاتورة بيع دون اتصال: ${ok.map(x => x.number).join('، ')}`, 'success');
            if (bad.length) toast(`تعذر ترحيل ${bad.length} فاتورة: ${bad.map(x => x.error).join(' | ')} — أُرسلت للمدير للمراجعة.`, 'danger');
            if (queueList().length) setTimeout(() => sync(), 500);
        } catch (e) { /* يُعاد لاحقاً */ } finally { busy = false; pill(); }
    }

    async function pill(state) {
        const el = document.getElementById('net-pill'); if (!el) return;
        const isOn = state ?? navigator.onLine, n = queueList().length;
        el.classList.remove('d-none', 'btn-outline-success', 'btn-outline-danger', 'btn-warning');
        el.classList.add(n ? 'btn-warning' : (isOn ? 'btn-outline-success' : 'btn-outline-danger'));
        el.querySelector('i').className = isOn ? 'bi bi-wifi' : 'bi bi-wifi-off';
        document.getElementById('net-text').textContent = n ? `${n} بانتظار المزامنة` : (isOn ? '' : 'دون اتصال');
    }

    function toast(msg, type) {
        let box = document.getElementById('pos-toasts');
        if (!box) { box = document.createElement('div'); box.id = 'pos-toasts'; box.style.cssText = 'position:fixed;bottom:12px;inset-inline-start:12px;z-index:2000;max-width:420px'; document.body.append(box); }
        const el = document.createElement('div');
        el.className = `alert alert-${type} shadow-sm py-2 small mb-2`; el.setAttribute('role', 'status'); el.textContent = msg;
        box.append(el); setTimeout(() => el.remove(), type === 'danger' ? 15000 : 7000);
    }

    window.POS_OFFLINE = {online, search, queue, sync, loadData};
    const whSel = document.getElementById('wh');
    const refresh = () => whSel && loadData(whSel.value);
    whSel?.addEventListener('change', refresh);
    document.getElementById('net-pill')?.addEventListener('click', () => sync(true));
    window.addEventListener('online', () => { pill(true); sync(); refresh(); });
    window.addEventListener('offline', () => pill(false));
    setInterval(() => sync(), 60000);
    setInterval(refresh, 15 * 60000);
    refresh(); pill(); sync();
    if ('serviceWorker' in navigator && window.isSecureContext) navigator.serviceWorker.register(cfg.sw).catch(() => {});
})();
