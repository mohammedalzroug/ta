<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockDocument;
use App\Models\Warehouse;
use App\Services\Inventory\StockDocumentService;
use Illuminate\Http\Request;

class StockDocumentController extends Controller
{
    private const PERMS = ['opening' => 'stock.opening', 'adjustment' => 'stock.adjust', 'transfer' => 'stock.transfer', 'damage' => 'stock.adjust'];

    public function index(Request $request)
    {
        $branchIds = auth()->user()->allowedBranchIds();
        $docs = StockDocument::with(['warehouse', 'toWarehouse', 'creator'])
            ->when($branchIds, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $branchIds)
                ->orWhereIn('to_warehouse_id', Warehouse::whereIn('branch_id', $branchIds)->pluck('id'))))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('notes', 'like', "%{$v}%")))
            ->orderByDesc('doc_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('inventory.docs.index', ['docs' => $docs]);
    }

    public function create(Request $request, string $type)
    {
        $this->authorizeType($type);
        $copy = $request->old('lines') ? null : app(\App\Services\Inventory\DocumentCopier::class)->fromRef($request->query('copy'), $request->user());
        $old = collect($request->old('lines', []));
        if ($copy) {
            // للجرد: الأصناف فقط، والكمية الفعلية تُعدّ من جديد
            $old = collect($copy['lines'])->map(fn ($l) => $type === 'adjustment'
                ? ['item_id' => $l['item_id']]
                : ($type === 'opening' ? $l : array_diff_key($l, ['unit_cost' => 1, 'imei' => $type === 'damage' ? 1 : 0])));
        }
        $oldItems = Item::whereIn('id', $old->pluck('item_id')->filter())->get()->keyBy('id');

        return view('inventory.docs.create', [
            'type' => $type,
            'label' => StockDocument::TYPES[$type][0],
            'warehouses' => Warehouse::active()->allowedFor(auth()->user())->with('branch')->orderBy('branch_id')->get(),
            'allWarehouses' => Warehouse::active()->with('branch')->orderBy('branch_id')->get(),
            'categories' => ItemCategory::where('is_active', true)->orderBy('sort')->get(),
            'copy' => $copy,
            'oldLines' => $old->map(fn ($l) => isset($oldItems[$l['item_id'] ?? 0]) ? $l + [
                'name' => $oldItems[$l['item_id']]->name, 'code' => $oldItems[$l['item_id']]->code, 'track_imei' => $oldItems[$l['item_id']]->track_imei,
            ] : null)->filter()->values(),
        ]);
    }

    public function store(Request $request, string $type, StockDocumentService $service)
    {
        $this->authorizeType($type);
        $data = $request->validate([
            'doc_date' => 'required|date',
            'warehouse_id' => 'required|integer',
            'to_warehouse_id' => $type === 'transfer' ? 'required|integer|different:warehouse_id' : 'nullable',
            'notes' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'required|integer',
            'lines.*.qty' => 'nullable',
            'lines.*.counted_qty' => 'nullable',
            'lines.*.unit_cost' => 'nullable|string|max:30',
            'lines.*.imei' => 'nullable|string|max:255',
            'lines.*.notes' => 'nullable|string|max:255',
        ], ['to_warehouse_id.different' => 'المستودع المرسل والمستلم يجب أن يكونا مختلفين.']);

        // المستخدم يعمل على مستودعات فرعه فقط؛ في النقل يجوز أن يكون المستلم فرعاً آخر
        $allowed = Warehouse::active()->allowedFor(auth()->user())->pluck('id')->all();
        abort_unless(in_array((int) $data['warehouse_id'], $allowed, true), 403, 'هذا المستودع خارج صلاحياتك.');
        foreach ($data['lines'] as &$l) {
            unset($l['total_cost']); // داخلي للاستيراد فقط
        }
        unset($l);
        if (! auth()->user()->can('inventory.costs')) {
            foreach ($data['lines'] as &$l) {
                if ($type !== 'opening') {
                    unset($l['unit_cost']);
                }
            }
            unset($l);
        }

        $doc = match ($type) {
            'opening' => $service->postOpening($data),
            'adjustment' => $service->postAdjustment($data),
            'transfer' => $service->postTransfer($data),
            'damage' => $service->postDamage($data),
        };

        return redirect()->route('stock-docs.show', $doc)->with('success', "تم ترحيل {$doc->typeLabel()} رقم {$doc->number}.");
    }

    public function show(StockDocument $doc)
    {
        $branchIds = auth()->user()->allowedBranchIds();
        abort_if($branchIds && ! in_array($doc->branch_id, $branchIds, true) && ! in_array($doc->toWarehouse?->branch_id, $branchIds, true), 403);

        return view('inventory.docs.show', ['doc' => $doc->load(['lines.item', 'warehouse.branch', 'toWarehouse.branch', 'creator', 'journalEntry'])]);
    }

    private function authorizeType(string $type): void
    {
        abort_unless(isset(self::PERMS[$type]), 404);
        abort_unless(auth()->user()->can(self::PERMS[$type]), 403);
    }
}
