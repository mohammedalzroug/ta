<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index()
    {
        return view('inventory.warehouses.index', ['warehouses' => Warehouse::with('branch')->orderBy('branch_id')->orderByDesc('is_default')->get(), 'multi' => Warehouse::multiEnabled()]);
    }

    public function create()
    {
        if (! Warehouse::multiEnabled()) {
            return redirect()->route('warehouses.index')->withErrors(['multi' => 'كل فرع له مستودع واحد. لإضافة مستودع ثانٍ فعّل «السماح بأكثر من مستودع في الفرع» من الإعدادات العامة.']);
        }
        return view('inventory.warehouses.form', ['warehouse' => new Warehouse(['is_active' => true]), 'branches' => Branch::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        abort_unless(Warehouse::multiEnabled(), 403, 'تعدد المستودعات غير مفعّل في الإعدادات.');
        $wh = Warehouse::create($this->validated($request));
        AuditLog::record('warehouse.create', "إضافة المستودع {$wh->name}", $wh);

        return redirect()->route('warehouses.index')->with('success', "تمت إضافة المستودع {$wh->name}.");
    }

    public function edit(Warehouse $warehouse)
    {
        return view('inventory.warehouses.form', ['warehouse' => $warehouse, 'branches' => Branch::orderBy('code')->get()]);
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $data = $this->validated($request, $warehouse);
        $hasStock = StockBalance::where('warehouse_id', $warehouse->id)->where('qty', '!=', 0)->exists();
        if ((int) $data['branch_id'] !== $warehouse->branch_id && $hasStock) {
            return back()->withErrors(['branch_id' => 'لا يمكن نقل مستودع فيه بضاعة إلى فرع آخر. انقل البضاعة أولاً بفاتورة نقل.'])->withInput();
        }
        if (! $data['is_active'] && $hasStock) {
            return back()->withErrors(['is_active' => 'لا يمكن إيقاف مستودع فيه بضاعة.'])->withInput();
        }
        $warehouse->update($data);
        AuditLog::record('warehouse.update', "تعديل المستودع {$warehouse->name}", $warehouse);

        return redirect()->route('warehouses.index')->with('success', 'تم حفظ المستودع.');
    }

    private function validated(Request $request, ?Warehouse $wh = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('warehouses')->ignore($wh)],
            'name' => 'required|string|max:100',
            'branch_id' => 'required|exists:branches,id',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
