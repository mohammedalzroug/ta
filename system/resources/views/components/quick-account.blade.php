@props(['types' => null, 'id' => 'qacc', 'lydOnly' => false])
@can('accounts.manage')
@php $qParents = \App\Http\Controllers\AccountController::quickParents($types); $typeNames = \App\Models\Account::TYPES; @endphp
<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#{{ $id }}" title="إضافة حساب جديد في دليل الحسابات"><i class="bi bi-plus-circle"></i> حساب جديد</button>
@push('modals')
<div class="modal fade" id="{{ $id }}" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title"><i class="bi bi-diagram-3"></i> حساب جديد في دليل الحسابات</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">تحت الحساب الرئيسي</label>
            <select class="form-select qa-parent"><option value="">— اختر —</option>
                @foreach ($qParents->groupBy('type') as $t => $list)<optgroup label="{{ $typeNames[$t] ?? $t }}">
                    @foreach ($list as $g)@continue($lydOnly && $g->isForeign())<option value="{{ $g->id }}" data-cur="{{ $g->isForeign() ? 'USD' : '' }}">{{ $g->code }} — {{ $g->name }}</option>@endforeach
                </optgroup>@endforeach
            </select></div>
        <div class="mb-2"><label class="form-label">اسم الحساب</label><input class="form-control qa-name" maxlength="150"></div>
        <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">الرقم <span class="small text-muted">(فارغ = تلقائي)</span></label><input class="form-control num qa-code" maxlength="20"></div>
            <div class="col-6 {{ $lydOnly ? 'd-none' : '' }}"><label class="form-label">العملة</label><select class="form-select qa-cur"><option value="LYD">دينار</option>@unless ($lydOnly)<option value="USD">دولار</option>@endunless</select></div>
        </div>
        <div class="small text-muted">العملاء والموردون يُضافون من شاشاتهم، والمخزون من الأصناف.</div>
        <div class="small text-danger qa-err"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-brand qa-save">حفظ واختيار</button></div>
</div></div></div>
<script>
(() => {
    const m = document.getElementById(@json($id)), err = m.querySelector('.qa-err');
    m.querySelector('.qa-parent').addEventListener('change', e => { if (e.target.selectedOptions[0]?.dataset.cur) m.querySelector('.qa-cur').value = 'USD'; });
    m.querySelector('.qa-save').addEventListener('click', async ev => {
        err.textContent = ''; ev.target.disabled = true;
        try {
            const r = await fetch(@json(route('accounts.quick')), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                body: JSON.stringify({parent_id: m.querySelector('.qa-parent').value, name: m.querySelector('.qa-name').value, code: m.querySelector('.qa-code').value, currency_code: m.querySelector('.qa-cur').value})});
            const d = await r.json();
            if (!r.ok) { err.textContent = d.message || Object.values(d.errors || {}).flat().join(' — ') || 'تعذر الحفظ'; return; }
            m.querySelector('.qa-name').value = ''; m.querySelector('.qa-code').value = '';
            bootstrap.Modal.getInstance(m).hide();
            document.dispatchEvent(new CustomEvent('account-created', {detail: d}));
        } catch (e) { err.textContent = 'تعذر الاتصال'; } finally { ev.target.disabled = false; }
    });
})();
</script>
@endpush
@endcan
