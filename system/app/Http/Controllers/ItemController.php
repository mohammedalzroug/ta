<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBalance;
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
            ->orderBy('name')->paginate(per_page(30))->withQueryString();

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
        $extra = $data['extra_barcodes'];
        unset($data['extra_barcodes']);
        $item = Item::create($data);
        $this->syncBarcodes($item, $extra);
        AuditLog::record('item.create', "إضافة الصنف {$item->code} {$item->name}", $item);

        return redirect()->route($request->input('after') === 'new' ? 'items.create' : 'items.index')
            ->with('success', "تمت إضافة الصنف {$item->name}.");
    }

    /** إضافة صنف سريعة من داخل فاتورة المشتريات (JSON) — الكود يُولّد تلقائياً */
    public function quickStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'category_id' => 'nullable|exists:item_categories,id',
            'category_name' => 'nullable|string|max:100',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('items', 'barcode'), Rule::unique('item_barcodes', 'barcode')],
            'unit' => 'nullable|string|max:20',
            'sale_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'track_imei' => 'nullable|boolean',
            'warranty_period' => 'nullable|integer|min:0|max:999',
            'warranty_unit' => 'nullable|in:day,month,year',
        ], ['barcode.unique' => 'الباركود مستخدم لصنف آخر.']);
        if (empty($data['category_id']) && trim((string) ($data['category_name'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'اختر القسم أو اكتب قسماً جديداً.']);
        }
        if (Item::where('name', trim($data['name']))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'يوجد صنف بنفس الاسم. ابحث عنه وأضفه للفاتورة.']);
        }
        $item = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $catId = $data['category_id'] ?? ItemCategory::firstOrCreate(['name' => trim($data['category_name'])], ['is_active' => true, 'sort' => (int) ItemCategory::max('sort') + 1])->id;

            return Item::create([
                'code' => Item::nextCode(), 'name' => trim($data['name']), 'category_id' => $catId,
                'barcode' => trim((string) ($data['barcode'] ?? '')) ?: null, 'unit' => trim((string) ($data['unit'] ?? '')) ?: 'قطعة',
                'sale_price' => $data['sale_price'] ?? 0, 'wholesale_price' => $data['wholesale_price'] ?? null,
                'track_imei' => (bool) ($data['track_imei'] ?? false), 'is_active' => true, 'min_qty' => 0,
                'warranty_period' => ((int) ($data['warranty_period'] ?? 0)) ?: null, 'warranty_unit' => $data['warranty_unit'] ?? 'month',
            ]);
        });
        AuditLog::record('item.create', "إضافة الصنف {$item->code} {$item->name} من فاتورة مشتريات", $item);

        return response()->json([
            'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'barcode' => $item->barcode, 'unit' => $item->unit,
            'category_id' => $item->category_id, 'category_name' => $item->category->name,
            'track_imei' => $item->track_imei, 'qty' => 0, 'unit_cost' => null, 'sale_price' => $item->sale_price, 'wholesale_price' => $item->wholesale_price,
        ], 201);
    }

    public function show(Request $request, Item $item, \App\Services\Inventory\ItemLedgerService $ledger)
    {
        $warehouses = Warehouse::allowedFor(auth()->user())->with('branch')->get();
        $f = ItemLedgerController::filters($request, $warehouses);

        return view('inventory.items.show', [
            'item' => $item->load('category'),
            'balances' => StockBalance::with('warehouse.branch')->where('item_id', $item->id)->whereIn('warehouse_id', $warehouses->pluck('id'))->get(),
            'warehouses' => $warehouses,
            'f' => $f,
            'ledger' => $ledger->build($item, $f['warehouse_ids'], $f['from'], $f['to'], $f['method']),
            'method' => $f['official'],
        ]);
    }

    /**
     * نافذة سريعة بحركة الصنف تُفتح من أي فاتورة أو مستند (ضغط أو زر الفأرة الأيمن).
     * المستودعات ضمن صلاحيات المستخدم فقط، ويمكن اختيار الفرع أو المستودع والفترة.
     */
    public function quick(Request $request, Item $item, \App\Services\Inventory\ItemLedgerService $ledger)
    {
        $warehouses = Warehouse::allowedFor(auth()->user())->with('branch')->orderBy('branch_id')->get();
        $f = ItemLedgerController::filters($request, $warehouses);

        return view('inventory.items.quick', [
            'item' => $item->load('category'),
            'balances' => StockBalance::with('warehouse')->where('item_id', $item->id)->whereIn('warehouse_id', $f['warehouse_ids'])->get(),
            'warehouses' => $warehouses,
            'f' => $f,
            // حركة الصنف كاملة للفترة (افتراضياً من بداية السنة المالية)، بنفس محتوى صفحة حركة الصنف
            'ledger' => $ledger->build($item, $f['warehouse_ids'], $f['from'], $f['to'], $f['official']),
            'method' => $f['official'],
            'multiWh' => ! $f['single'],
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
        $extra = $data['extra_barcodes'];
        unset($data['extra_barcodes']);
        $item->update($data);
        $this->syncBarcodes($item, $extra);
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
            // الاسم لا يتكرر: البحث والاستيراد من إكسل يتعرفان على الصنف باسمه
            'name' => ['required', 'string', 'max:150', Rule::unique('items')->ignore($item)],
            'category_id' => 'required|exists:item_categories,id',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('items')->ignore($item)],
            'unit' => 'required|string|max:20',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'min_qty' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:255',
            'image' => 'nullable|image|max:4096',
            'extra_barcodes' => 'nullable|string|max:2000',
            'warranty_period' => 'nullable|integer|min:0|max:999',
            'warranty_unit' => 'nullable|in:day,month,year',
        ], ['name.unique' => 'يوجد صنف آخر بنفس الاسم. ميّز الاسم (اللون، السعة...) أو استخدم الصنف الموجود.', 'code.unique' => 'كود الصنف مستخدم لصنف آخر.']);
        // الضمان اختياري: يُفعّل بالمفتاح ثم المدة
        $data['warranty_period'] = $request->boolean('has_warranty') && (int) ($data['warranty_period'] ?? 0) > 0 ? (int) $data['warranty_period'] : null;
        $data['warranty_unit'] = $data['warranty_unit'] ?? 'month';
        $data['barcode'] = trim((string) ($data['barcode'] ?? '')) ?: null;
        // باركودات إضافية: سطر لكل باركود، لا تتكرر مع أي صنف آخر
        $extra = collect(preg_split('/[\r\n,]+/', (string) ($data['extra_barcodes'] ?? '')))->map(fn ($b) => trim($b))->filter()
            ->reject(fn ($b) => $b === $data['barcode'])->unique()->values();
        $all = $extra->concat(array_filter([$data['barcode']]));
        foreach ($extra as $b) {
            if (mb_strlen($b) > 64) {
                throw \Illuminate\Validation\ValidationException::withMessages(['extra_barcodes' => "الباركود {$b} أطول من 64 حرفاً."]);
            }
        }
        $taken = Item::whereIn('barcode', $all)->when($item, fn ($q) => $q->whereKeyNot($item->id))->pluck('barcode')
            ->merge(\App\Models\ItemBarcode::whereIn('barcode', $all)->when($item, fn ($q) => $q->where('item_id', '!=', $item->id))->pluck('barcode'));
        if ($taken->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['extra_barcodes' => 'الباركود مستخدم لصنف آخر: '.$taken->unique()->join('، ')]);
        }
        $data['extra_barcodes'] = $extra->all();
        unset($data['image']);
        $data['min_qty'] = (int) ($data['min_qty'] ?? 0);
        foreach (['is_spare_part', 'track_imei', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['web_visible'] = $request->has('web_visible') ? $request->boolean('web_visible') : ($item?->web_visible ?? true);

        return $data;
    }

    private function syncBarcodes(Item $item, array $codes): void
    {
        $item->barcodes()->whereNotIn('barcode', $codes)->delete();
        foreach ($codes as $code) {
            $item->barcodes()->firstOrCreate(['barcode' => $code]);
        }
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
