<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $whIds = Warehouse::allowedFor(auth()->user())->pluck('id');
        $items = Item::with('category')
            ->withSum(['balances as stock_qty' => fn ($q) => $q->whereIn('warehouse_id', $whIds)], 'qty')
            ->search($request->query('q'))
            ->when($request->query('category_id'), fn ($q, $v) => $q->where('category_id', $v))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('inventory.items.index', ['items' => $items, 'categories' => ItemCategory::orderBy('sort')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('inventory.items.form', ['item' => new Item(['code' => Item::nextCode(), 'is_active' => true]), 'categories' => ItemCategory::where('is_active', true)->orderBy('sort')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['image'] = $request->hasFile('image') ? $this->saveImage($request->file('image')) : null;
        $item = Item::create($data);
        AuditLog::record('item.create', "إضافة الصنف {$item->code} {$item->name}", $item);

        return redirect()->route($request->input('after') === 'new' ? 'items.create' : 'items.index')
            ->with('success', "تمت إضافة الصنف {$item->name}.");
    }

    public function show(Request $request, Item $item)
    {
        $warehouses = Warehouse::allowedFor(auth()->user())->with('branch')->get();
        $whIds = $warehouses->pluck('id');
        $whFilter = $request->query('warehouse_id');

        return view('inventory.items.show', [
            'item' => $item->load('category'),
            'balances' => StockBalance::with('warehouse.branch')->where('item_id', $item->id)->whereIn('warehouse_id', $whIds)->get(),
            'warehouses' => $warehouses,
            'movements' => StockMovement::with('warehouse')->where('item_id', $item->id)
                ->whereIn('warehouse_id', $whFilter ? [$whFilter] : $whIds)
                ->orderByDesc('id')->paginate(30)->withQueryString(),
            'method' => \App\Models\FiscalYear::current()?->valuation_method ?? 'average',
        ]);
    }

    /** نافذة سريعة بحركة الصنف تُفتح من أي مستند أو فاتورة */
    public function quick(Item $item)
    {
        $whIds = Warehouse::allowedFor(auth()->user())->pluck('id');

        return view('inventory.items.quick', [
            'item' => $item->load('category'),
            'balances' => StockBalance::with('warehouse')->where('item_id', $item->id)->whereIn('warehouse_id', $whIds)->get(),
            'movements' => StockMovement::with('warehouse')->where('item_id', $item->id)->whereIn('warehouse_id', $whIds)->orderByDesc('id')->limit(15)->get(),
            'method' => \App\Models\FiscalYear::current()?->valuation_method ?? 'average',
        ]);
    }

    public function edit(Item $item)
    {
        return view('inventory.items.form', ['item' => $item, 'categories' => ItemCategory::orderBy('sort')->get()]);
    }

    public function update(Request $request, Item $item)
    {
        $data = $this->validated($request, $item);
        if ($request->hasFile('image')) {
            $this->deleteImage($item->image);
            $data['image'] = $this->saveImage($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $this->deleteImage($item->image);
            $data['image'] = null;
        }
        $item->update($data);
        AuditLog::record('item.update', "تعديل الصنف {$item->code} {$item->name}", $item);

        return redirect()->route('items.show', $item)->with('success', 'تم حفظ الصنف.');
    }

    public function destroy(Item $item)
    {
        if ($item->movements()->exists()) {
            return back()->withErrors(['item' => 'للصنف حركات مخزنية، لا يمكن حذفه. يمكنك إيقافه.']);
        }
        $this->deleteImage($item->image);
        AuditLog::record('item.delete', "حذف الصنف {$item->code} {$item->name}", $item);
        $item->delete();

        return redirect()->route('items.index')->with('success', 'تم حذف الصنف.');
    }

    private function validated(Request $request, ?Item $item = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('items')->ignore($item)],
            'name' => 'required|string|max:150',
            'category_id' => 'required|exists:item_categories,id',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('items')->ignore($item)],
            'unit' => 'required|string|max:20',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'min_qty' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:255',
            'image' => 'nullable|image|max:4096',
        ]);
        unset($data['image']);
        $data['min_qty'] = (int) ($data['min_qty'] ?? 0);
        $data['barcode'] = ($data['barcode'] ?? null) ?: null;
        foreach (['is_spare_part', 'track_imei', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return $data;
    }

    /** حفظ الصورة في public/uploads/items مع تصغيرها لتكون خفيفة على الهاتف */
    private function saveImage(UploadedFile $file): string
    {
        $dir = public_path('uploads/items');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = Str::random(20);
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring(file_get_contents($file->getRealPath())) : false;
        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $scale = min(1, 600 / max($w, $h));
            $dst = imagecreatetruecolor(max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale)));
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            imagejpeg($dst, "{$dir}/{$name}.jpg", 82);

            return "{$name}.jpg";
        }
        $file->move($dir, $name.'.'.$file->extension());

        return $name.'.'.$file->extension();
    }

    private function deleteImage(?string $image): void
    {
        if ($image && is_file(public_path('uploads/items/'.$image))) {
            @unlink(public_path('uploads/items/'.$image));
        }
    }
}
