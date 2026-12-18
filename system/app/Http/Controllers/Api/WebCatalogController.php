<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * واجهة الموقع الإلكتروني (قراءة فقط): الأصناف النشطة الظاهرة في الموقع، بسعر البيع والتوفر.
 * لا تُرسل أي تكلفة أو ربح أو بيانات عملاء.
 * الإعدادات: إظهار الكمية أو الحالة فقط، حد «كمية محدودة»، الفروع المشمولة، التوفر لكل فرع، سعر الدولار.
 */
class WebCatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'in_stock' => 'nullable|boolean',
            'sort' => 'nullable|in:name,price,price_desc,newest',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $warehouses = $this->warehouses();
        $stock = StockBalance::query()->whereIn('warehouse_id', $warehouses->keys())->selectRaw('item_id, SUM(qty) as total')->groupBy('item_id');
        $q = $this->visible()->with(['category', 'barcodes'])->search($data['q'] ?? null)
            ->when($data['category'] ?? null, fn ($w, $c) => $w->whereHas('category', fn ($k) => ctype_digit($c) ? $k->whereKey((int) $c) : $k->where('name', $c)))
            ->when($request->boolean('in_stock'), fn ($w) => $w->whereIn('id', StockBalance::query()->whereIn('warehouse_id', $warehouses->keys())
                ->select('item_id')->groupBy('item_id')->havingRaw('SUM(qty) > 0')));
        match ($data['sort'] ?? 'name') {
            'price' => $q->orderBy('sale_price'),
            'price_desc' => $q->orderByDesc('sale_price'),
            'newest' => $q->orderByDesc('id'),
            default => $q->orderBy('name'),
        };
        $page = $q->paginate((int) ($data['per_page'] ?? 50));
        $balances = $this->balances($page->getCollection()->pluck('id'), $warehouses);
        $rate = $this->usdRate();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Item $i) => $this->present($i, $balances[$i->id] ?? collect(), $warehouses, $rate))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'currency' => 'LYD', 'generated_at' => now()->toIso8601String(),
        ]);
    }

    /** صنف واحد بالكود أو الباركود (الرئيسي أو الإضافي) */
    public function show(string $code): JsonResponse
    {
        $item = $this->visible()->with(['category', 'barcodes'])->where('code', $code)->first()
            ?? (($found = Item::findByBarcode($code)) && $found->is_active && $found->web_visible ? $found->load('category', 'barcodes') : null);
        if (! $item) {
            return response()->json(['error' => 'not_found', 'message' => 'الصنف غير موجود.'], 404);
        }
        $warehouses = $this->warehouses();

        return response()->json(['data' => $this->present($item, $this->balances(collect([$item->id]), $warehouses)[$item->id] ?? collect(), $warehouses, $this->usdRate()),
            'generated_at' => now()->toIso8601String()]);
    }

    public function categories(): JsonResponse
    {
        $counts = $this->visible()->selectRaw('category_id, COUNT(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

        return response()->json(['data' => ItemCategory::where('is_active', true)->orderBy('sort')->get()
            ->filter(fn ($c) => ($counts[$c->id] ?? 0) > 0)
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'items' => (int) $counts[$c->id]])->values()]);
    }

    private function visible()
    {
        return Item::query()->where('is_active', true)->where('web_visible', true);
    }

    /** المستودعات المشمولة: النشطة في الفروع المختارة في الإعدادات (فارغ = كل الفروع) */
    private function warehouses(): Collection
    {
        $branches = array_filter(array_map('intval', explode(',', (string) setting('web_api_branches', ''))));

        return Warehouse::query()->active()->when($branches, fn ($q) => $q->whereIn('branch_id', $branches))->get()->keyBy('id');
    }

    /** @return Collection<int, Collection<int, StockBalance>> */
    private function balances(Collection $itemIds, Collection $warehouses): Collection
    {
        return StockBalance::query()->whereIn('item_id', $itemIds)->whereIn('warehouse_id', $warehouses->keys())->get()->groupBy('item_id');
    }

    private function usdRate(): ?float
    {
        if (setting('web_api_usd', '0') !== '1') {
            return null;
        }
        $rate = (float) ExchangeRate::rateFor('USD', now()->toDateString());

        return $rate > 0 ? $rate : null;
    }

    private function availability(int $qty): array
    {
        $low = max(0, (int) setting('web_api_low', '3'));
        [$status, $label] = $qty <= 0 ? ['out_of_stock', 'غير متوفر'] : ($qty <= $low ? ['low_stock', 'كمية محدودة'] : ['in_stock', 'متوفر']);
        $out = ['status' => $status, 'label' => $label];
        if (setting('web_api_qty_mode', 'status') === 'qty') {
            $out['qty'] = max(0, $qty);
        }

        return $out;
    }

    private function present(Item $i, Collection $bal, Collection $warehouses, ?float $rate): array
    {
        $qty = (int) round($bal->sum(fn ($b) => (float) $b->qty));
        $row = [
            'code' => $i->code,
            'name' => $i->name,
            'category' => $i->category?->name,
            'barcodes' => $i->allBarcodes(),
            'unit' => $i->unit,
            'description' => $i->description,
            'image' => $i->imageUrl(),
            'price' => ['lyd' => number_format((float) $i->sale_price, 3, '.', ''), 'usd' => $rate ? number_format((float) $i->sale_price / $rate, 2, '.', '') : null],
            'availability' => $this->availability($qty),
            'updated_at' => $i->updated_at?->toIso8601String(),
        ];
        if (setting('web_api_by_branch', '0') === '1') {
            $names = Branch::whereIn('id', $warehouses->pluck('branch_id')->unique())->pluck('name', 'id');
            $row['branches'] = $warehouses->groupBy('branch_id')->map(fn ($whs, $bid) => ['branch' => $names[$bid] ?? '']
                + $this->availability((int) round($bal->whereIn('warehouse_id', $whs->pluck('id'))->sum(fn ($b) => (float) $b->qty))))->values();
        }

        return $row;
    }
}
