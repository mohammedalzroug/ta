<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseRequest;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseRequestService;
use App\Services\Purchasing\ShortageService;
use Illuminate\Http\Request;

/** نواقص المحل وطلبات الشراء */
class PurchaseRequestController extends Controller
{
    public function shortages(Request $request, ShortageService $service)
    {
        $user = $request->user();
        $warehouses = Warehouse::active()->allowedFor($user)->orderBy('branch_id')->get();
        $wh = $request->query('warehouse_id') ? $warehouses->firstWhere('id', (int) $request->query('warehouse_id')) : null;
        $ids = $wh ? [$wh->id] : ($user->allowedBranchIds() ? $warehouses->pluck('id')->all() : null);
        $days = (int) $request->query('days', 30);
        $cover = (int) $request->query('cover', 30);

        return view('purchasing.requests.shortages', [
            'rows' => $service->list($ids, $days, $cover, $request->integer('category_id') ?: null, $request->boolean('all')),
            'warehouses' => $warehouses, 'categories' => ItemCategory::orderBy('sort')->orderBy('name')->get(),
            'days' => max(1, min(365, $days)), 'cover' => max(1, min(365, $cover)),
            'showCost' => $user->can('inventory.costs'),
        ]);
    }

    public function index(Request $request)
    {
        $reqs = PurchaseRequest::with('supplier', 'creator')->withCount('lines')->allowedFor($request->user())
            ->when(isset(PurchaseRequest::STATUSES[$request->query('status', '')]), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')->paginate(per_page(30))->withQueryString();

        return view('purchasing.requests.index', ['reqs' => $reqs]);
    }

    public function create(Request $request)
    {
        // أسطر مقترحة من شاشة النواقص: lines[n][item_id], lines[n][qty]
        $pre = collect($request->query('lines', []))->filter(fn ($l) => ! empty($l['item_id']) && ! empty($l['pick']));
        $items = Item::whereIn('id', $pre->pluck('item_id'))->get()->keyBy('id');
        $stock = StockBalance::whereIn('item_id', $items->keys())->groupBy('item_id')->selectRaw('item_id, SUM(qty) q')->pluck('q', 'item_id');
        $lines = $pre->map(fn ($l) => isset($items[$l['item_id']]) ? $this->lineFor($items[$l['item_id']], (int) ($l['qty'] ?? 1), (int) ($stock[$l['item_id']] ?? 0)) : null)
            ->filter()->values();

        return view('purchasing.requests.form', ['pr' => null, 'lines' => $lines, 'suppliers' => Supplier::active()->orderBy('name')->get()]);
    }

    public function store(Request $request, PurchaseRequestService $service)
    {
        $pr = $service->save($this->validated($request), $request->user());

        return redirect()->route('purchase-requests.show', $pr)->with('success', "تم حفظ طلب الشراء {$pr->number}.");
    }

    public function show(Request $request, PurchaseRequest $pr)
    {
        $this->authorizeRequest($request, $pr);

        return view('purchasing.requests.show', ['pr' => $pr->load('lines.item', 'supplier', 'creator', 'branch', 'invoice'),
            'showCost' => $request->user()->can('inventory.costs')]);
    }

    public function edit(Request $request, PurchaseRequest $pr)
    {
        $this->authorizeRequest($request, $pr);
        abort_unless($pr->isOpen(), 403);
        $lines = $pr->lines()->with('item')->get()->map(fn ($l) => ['item_id' => $l->item_id, 'name' => $l->name, 'code' => $l->item?->code, 'qty' => $l->qty,
            'unit_cost' => $l->unit_cost, 'sale_price' => $l->sale_price, 'stock' => $l->current_qty, 'note' => $l->note]);

        return view('purchasing.requests.form', ['pr' => $pr, 'lines' => $lines, 'suppliers' => Supplier::active()->orderBy('name')->get()]);
    }

    public function update(Request $request, PurchaseRequest $pr, PurchaseRequestService $service)
    {
        $this->authorizeRequest($request, $pr);
        $service->save($this->validated($request), $request->user(), $pr);

        return redirect()->route('purchase-requests.show', $pr)->with('success', 'تم تعديل طلب الشراء.');
    }

    public function status(Request $request, PurchaseRequest $pr, PurchaseRequestService $service)
    {
        $this->authorizeRequest($request, $pr);
        $service->setStatus($pr, (string) $request->input('status'), $request->user());

        return back()->with('success', 'تم تحديث حالة الطلب: '.$pr->statusLabel());
    }

    private function lineFor(Item $i, int $qty, int $stock): array
    {
        return ['item_id' => $i->id, 'name' => $i->name, 'code' => $i->code, 'qty' => max(1, $qty), 'unit_cost' => $i->last_cost,
            'sale_price' => $i->sale_price, 'stock' => $stock, 'note' => null];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'request_date' => 'required|date', 'supplier_id' => 'nullable|integer', 'notes' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1', 'lines.*.item_id' => 'nullable|integer', 'lines.*.name' => 'nullable|string|max:200',
            'lines.*.qty' => 'nullable|integer|min:0', 'lines.*.unit_cost' => 'nullable|numeric|min:0', 'lines.*.sale_price' => 'nullable|numeric|min:0',
            'lines.*.note' => 'nullable|string|max:200',
        ]);
    }

    private function authorizeRequest(Request $request, PurchaseRequest $pr): void
    {
        abort_unless(PurchaseRequest::allowedFor($request->user())->whereKey($pr->id)->exists(), 403);
    }
}
