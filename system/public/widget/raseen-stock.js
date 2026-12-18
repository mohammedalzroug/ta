/*!
 * رَصين ERP — صندوق بحث الأصناف للموقع الإلكتروني (أسعار وتوفر، قراءة فقط)
 * <div id="raseen-stock"></div>
 * <script src=".../widget/raseen-stock.js" data-api=".../api/v1" data-key="..." data-target="raseen-stock" defer></script>
 * خيارات: data-per-page (افتراضي 12)، data-category (قسم ثابت)، data-in-stock="1" (المتوفر فقط)، data-title
 */
(function () {
  'use strict';
  var me = document.currentScript || document.querySelector('script[src*="raseen-stock.js"]');
  if (!me) return;
  var api = (me.dataset.api || '').replace(/\/$/, ''), key = me.dataset.key || '';
  var host = document.getElementById(me.dataset.target || 'raseen-stock');
  if (!api || !host) return;
  var perPage = parseInt(me.dataset.perPage || '12', 10), fixedCat = me.dataset.category || '', onlyStock = me.dataset.inStock === '1';

  var css = '.rsn{font-family:Tahoma,"Segoe UI",Arial,sans-serif;direction:rtl;color:#1f2a44}' +
    '.rsn *{box-sizing:border-box}.rsn-bar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}' +
    '.rsn-bar input,.rsn-bar select{flex:1 1 180px;padding:10px 12px;border:1px solid #d6dbe8;border-radius:10px;font:inherit;font-size:15px}' +
    '.rsn-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}' +
    '.rsn-card{border:1px solid #e3e7f0;border-radius:14px;padding:10px;background:#fff;display:flex;flex-direction:column;gap:6px}' +
    '.rsn-img{aspect-ratio:1;border-radius:10px;background:#f2f4fa center/cover no-repeat;display:flex;align-items:center;justify-content:center;color:#a3abc2;font-size:28px}' +
    '.rsn-name{font-weight:700;font-size:14px;line-height:1.4}.rsn-cat{font-size:12px;color:#6b7489}' +
    '.rsn-price{font-weight:800;font-size:16px;color:#3046c9}.rsn-price small{font-weight:600;color:#6b7489;font-size:12px}' +
    '.rsn-badge{display:inline-block;padding:2px 9px;border-radius:20px;font-size:12px;font-weight:700}' +
    '.rsn-in_stock{background:#e3f6ea;color:#16803c}.rsn-low_stock{background:#fff4d6;color:#9a6700}.rsn-out_of_stock{background:#eef0f4;color:#6b7489}' +
    '.rsn-br{font-size:12px;color:#6b7489}.rsn-more{display:block;margin:14px auto 0;padding:9px 22px;border:0;border-radius:10px;background:#4361ee;color:#fff;font:inherit;cursor:pointer}' +
    '.rsn-msg{padding:16px;text-align:center;color:#6b7489}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); };
  host.className += ' rsn';
  host.innerHTML = (me.dataset.title ? '<h3>' + esc(me.dataset.title) + '</h3>' : '') +
    '<div class="rsn-bar"><input type="search" placeholder="ابحث باسم الجهاز أو الصنف..." aria-label="بحث">' +
    (fixedCat ? '' : '<select aria-label="القسم"><option value="">كل الأقسام</option></select>') + '</div>' +
    '<div class="rsn-grid"></div><div class="rsn-msg"></div><button class="rsn-more" type="button" hidden>المزيد</button>';
  var input = host.querySelector('input'), sel = host.querySelector('select'), grid = host.querySelector('.rsn-grid'),
      msg = host.querySelector('.rsn-msg'), more = host.querySelector('.rsn-more'), page = 1, timer, seq = 0;

  function get(path) {
    return fetch(api + path, {headers: {'X-Api-Key': key, 'Accept': 'application/json'}}).then(function (r) {
      return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || r.status); return j; });
    });
  }
  function card(i) {
    var a = i.availability;
    return '<div class="rsn-card"><div class="rsn-img"' + (i.image ? ' style="background-image:url(\'' + esc(i.image) + '\')"' : '') + '>' + (i.image ? '' : '📱') + '</div>' +
      '<div class="rsn-name">' + esc(i.name) + '</div>' + (i.category ? '<div class="rsn-cat">' + esc(i.category) + '</div>' : '') +
      '<div class="rsn-price">' + Number(i.price.lyd).toLocaleString('en-US', {maximumFractionDigits: 3}) + ' <small>د.ل</small>' +
      (i.price.usd ? ' <small>· $' + esc(i.price.usd) + '</small>' : '') + '</div>' +
      '<div><span class="rsn-badge rsn-' + esc(a.status) + '">' + esc(a.label) + (a.qty !== undefined && a.qty > 0 ? ' (' + a.qty + ')' : '') + '</span></div>' +
      (i.branches || []).map(function (b) { return '<div class="rsn-br">' + esc(b.branch) + ': ' + esc(b.label) + '</div>'; }).join('') + '</div>';
  }
  function load(reset) {
    if (reset) { page = 1; grid.innerHTML = ''; }
    var my = ++seq, cat = fixedCat || (sel ? sel.value : '');
    msg.textContent = 'جاري التحميل...'; more.hidden = true;
    get('/items?per_page=' + perPage + '&page=' + page + (input.value.trim() ? '&q=' + encodeURIComponent(input.value.trim()) : '') +
        (cat ? '&category=' + encodeURIComponent(cat) : '') + (onlyStock ? '&in_stock=1' : '')).then(function (j) {
      if (my !== seq) return;
      grid.insertAdjacentHTML('beforeend', j.data.map(card).join(''));
      msg.textContent = j.meta.total ? '' : 'لا توجد نتائج.';
      more.hidden = j.meta.page >= j.meta.last_page;
    }).catch(function (e) { if (my === seq) msg.textContent = 'تعذّر عرض الأصناف حالياً.'; if (window.console) console.warn('raseen-stock:', e.message); });
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { load(true); }, 350); });
  if (sel) {
    sel.addEventListener('change', function () { load(true); });
    get('/categories').then(function (j) {
      sel.insertAdjacentHTML('beforeend', j.data.map(function (c) { return '<option value="' + c.id + '">' + esc(c.name) + '</option>'; }).join(''));
    }).catch(function () {});
  }
  more.addEventListener('click', function () { page++; load(false); });
  load(true);
})();
