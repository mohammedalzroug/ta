<?php

namespace App\Http\Controllers;

use App\Models\StockDocument;
use App\Models\Warehouse;
use App\Services\Inventory\StockImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** استيراد الرصيد الافتتاحي للمخزون من إكسل: قالب ← رفع ← مراجعة ← ترحيل */
class StockImportController extends Controller
{
    public function create(Request $request)
    {
        return view('inventory.import', [
            'warehouses' => Warehouse::active()->allowedFor($request->user())->with('branch')->orderBy('branch_id')->get(),
            'recent' => StockDocument::with('warehouse')->where('type', 'opening')->latest('id')->limit(10)->get(),
        ]);
    }

    public function template(Request $request, StockImportService $service)
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $service->template($path, $request->boolean('items'));

        return response()->download($path, $request->boolean('items') ? 'رصيد-افتتاحي-بالأصناف.xlsx' : 'قالب-رصيد-افتتاحي.xlsx')->deleteFileAfterSend();
    }

    public function preview(Request $request, StockImportService $service)
    {
        $data = $request->validate([
            'file' => 'required|file|max:10240|mimes:xlsx,csv,txt',
            'warehouse_id' => 'required|integer',
            'doc_date' => 'required|date',
            'create_items' => 'nullable|boolean',
            'update_prices' => 'nullable|boolean',
        ]);
        $wh = Warehouse::active()->allowedFor($request->user())->findOrFail($data['warehouse_id']);
        $create = $request->boolean('create_items') && $request->user()->can('items.manage');
        $file = $request->file('file');
        $parsed = $service->parse($file->getRealPath(), $file->getClientOriginalExtension(), $create);
        $token = Str::random(32);
        Cache::put("stock-import.{$request->user()->id}.{$token}", ['parsed' => $parsed, 'warehouse_id' => $wh->id, 'doc_date' => $data['doc_date'],
            'update_prices' => $request->boolean('update_prices'), 'file' => $file->getClientOriginalName()], now()->addHour());

        return view('inventory.import-preview', ['p' => $parsed, 'token' => $token, 'wh' => $wh, 'date' => $data['doc_date'], 'file' => $file->getClientOriginalName(),
            'updatePrices' => $request->boolean('update_prices')]);
    }

    public function store(Request $request, StockImportService $service)
    {
        $token = (string) $request->input('token');
        $key = "stock-import.{$request->user()->id}.{$token}";
        $s = Cache::get($key);
        if (! $s) {
            return redirect()->route('stock-import.create')->withErrors(['file' => 'انتهت صلاحية المراجعة، ارفع الملف من جديد.']);
        }
        $doc = $service->import($s['parsed'], ['warehouse_id' => $s['warehouse_id'], 'doc_date' => $s['doc_date'], 'notes' => 'رصيد افتتاحي من ملف '.$s['file']],
            $request->user(), $s['update_prices']);
        Cache::forget($key);

        return redirect()->route('stock-docs.show', $doc)->with('success', "تم ترحيل الرصيد الافتتاحي {$doc->number}: ".count($doc->lines).' صنف بقيمة '.money($doc->total_cost).'.');
    }
}
