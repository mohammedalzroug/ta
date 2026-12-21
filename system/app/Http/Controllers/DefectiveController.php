<?php

namespace App\Http\Controllers;

use App\Models\SalesReturnLine;
use App\Models\Supplier;
use App\Services\Sales\DefectiveService;
use Illuminate\Http\Request;

/** الأجهزة المعطوبة المرتجعة: قرار المحاسب (إتلاف، إرجاع للمورد، صالح للبيع) */
class DefectiveController extends Controller
{
    public function index(Request $request, DefectiveService $service)
    {
        $status = $request->query('status', 'pending');
        $ids = $request->user()->allowedBranchIds();
        $base = SalesReturnLine::query()->where('defective', true)
            ->whereHas('salesReturn', fn ($r) => $r->when($ids, fn ($q) => $q->whereIn('branch_id', $ids)));
        $rows = (clone $base)->with(['item', 'salesReturn.warehouse', 'salesReturn.invoice', 'decider', 'invoiceLine'])
            ->when($status !== 'all', fn ($q) => $q->where('defect_status', $status))
            ->orderByDesc('id')->paginate(per_page(30))->withQueryString();
        $counts = (clone $base)->selectRaw('defect_status, COUNT(*) n')->groupBy('defect_status')->pluck('n', 'defect_status');
        $sources = $status === 'pending' ? $rows->getCollection()->mapWithKeys(fn ($l) => [$l->id => $service->sourcePurchase($l)]) : collect();

        return view('sales.defective.index', [
            'rows' => $rows, 'status' => $status, 'counts' => $counts, 'sources' => $sources,
            'suppliers' => $status === 'pending' ? Supplier::orderBy('name')->get(['id', 'name', 'currency_code']) : collect(),
        ]);
    }

    public function decide(Request $request, SalesReturnLine $line, DefectiveService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:damage,supplier,restock',
            'supplier_id' => 'nullable|integer',
            'unit_price' => 'nullable|string|max:30',
            'fx_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:300',
        ]);
        abort_unless($line->defective, 404);
        if ($data['decision'] === 'supplier') {
            abort_unless($request->user()->can('purchases.return'), 403);
        }
        $done = match ($data['decision']) {
            'damage' => $service->damage($line, $request->user(), $data['notes'] ?? null),
            'supplier' => $service->toSupplier($line, $request->user(), $data),
            'restock' => $service->restock($line, $request->user(), $data['notes'] ?? null),
        };

        return back()->with('success', "تم: {$done->item->name} — ".SalesReturnLine::DEFECT[$done->defect_status][0].'.');
    }
}
