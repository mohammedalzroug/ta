<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountingException;
use App\Models\Warehouse;
use App\Services\Inventory\StockCountImportService;
use Illuminate\Http\Request;

/** تسوية الجرد من إكسل: تنزيل قالب بأصناف المستودع، ورفع الكميات الفعلية لتحميلها في شاشة التسوية */
class StockCountImportController extends Controller
{
    public function template(Request $request, StockCountImportService $service)
    {
        $wh = Warehouse::active()->allowedFor($request->user())->findOrFail($request->query('warehouse_id'));
        $path = tempnam(sys_get_temp_dir(), 'cnt').'.xlsx';
        $service->template($path, $wh, $request->integer('category_id') ?: null, $request->boolean('in_stock'));

        return response()->download($path, 'stock-count-'.$wh->code.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    public function import(Request $request, StockCountImportService $service)
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:xlsx,csv,txt'], ['file.mimes' => 'الملف يجب أن يكون إكسل (xlsx) أو CSV.']);
        $file = $request->file('file');
        try {
            return response()->json($service->parse($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'تعذرت قراءة الملف. تأكد أنه ملف إكسل (xlsx) من القالب.'], 422);
        }
    }
}
