<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountingException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\OfflineSyncFailure;
use App\Models\SalesInvoice;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Sales\SalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * البيع دون إنترنت:
 *  - نقطة البيع تحفظ نسخة من الأصناف والأسعار والأرصدة على الجهاز.
 *  - عند انقطاع الاتصال تُحفظ الفاتورة على الجهاز بمعرّف فريد، وتُرسل عند عودة الاتصال.
 *  - المزامنة لا تكرر فاتورة (المعرّف فريد)، وما يتعذر ترحيله (رصيد نفد، تاريخ مقفل...) يُحفظ للمراجعة.
 */
class OfflineSalesController extends Controller
{
    /** بيانات الأصناف لمستودع (للبحث دون اتصال) */
    public function data(Request $request)
    {
        abort_unless($request->user()->can('sales.pos'), 403);
        $wh = Warehouse::allowedFor($request->user())->findOrFail($request->query('warehouse_id'));
        $qty = StockBalance::where('warehouse_id', $wh->id)->pluck('qty', 'item_id');
        $extra = ItemBarcode::query()->get(['item_id', 'barcode'])->groupBy('item_id')->map(fn ($g) => $g->pluck('barcode')->all());

        return response()->json([
            'warehouse_id' => $wh->id,
            'at' => now()->toIso8601String(),
            'items' => Item::where('is_active', true)->orderBy('name')->get()->map(fn (Item $i) => [
                'id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'barcode' => $i->barcode, 'barcodes' => $extra[$i->id] ?? [],
                'category_id' => $i->category_id, 'unit' => $i->unit, 'track_imei' => $i->track_imei, 'image' => null,
                'qty' => (int) ($qty[$i->id] ?? 0), 'sale_price' => $i->sale_price, 'wholesale_price' => $i->wholesale_price,
            ])->values(),
        ]);
    }

    /** استقبال فواتير البيع المحفوظة على الجهاز */
    public function sync(Request $request, SalesService $service)
    {
        $user = $request->user();
        abort_unless($user->can('sales.pos'), 403);
        $request->validate(['invoices' => 'required|array|max:200', 'invoices.*.uuid' => 'required|string|max:40', 'invoices.*.data' => 'required|array']);
        $results = [];
        foreach ($request->input('invoices') as $row) {
            $uuid = (string) $row['uuid'];
            $data = $row['data'];
            $data['client_uuid'] = $uuid;
            $results[] = ['uuid' => $uuid] + $this->postOne($data, $user, $row['saved_at'] ?? null);
        }

        return response()->json(['results' => $results]);
    }

    /** فواتير تعذر ترحيلها */
    public function index()
    {
        return view('sales.offline', ['failures' => OfflineSyncFailure::with('user')->whereNull('resolved_at')->latest()->paginate(per_page(30))]);
    }

    public function retry(Request $request, OfflineSyncFailure $failure)
    {
        $r = $this->postOne($failure->payload + ['client_uuid' => $failure->client_uuid], $failure->user, null);

        return $r['status'] === 'ok'
            ? back()->with('success', "تم ترحيل الفاتورة {$r['number']}.")
            : back()->withErrors(['offline' => $r['error']]);
    }

    public function dismiss(Request $request, OfflineSyncFailure $failure)
    {
        $failure->update(['resolved_at' => now()]);
        AuditLog::record('offline.dismiss', 'استبعاد فاتورة بيع دون اتصال لم تُرحّل', $failure, ['error' => $failure->error]);

        return back()->with('success', 'تم استبعاد الفاتورة من القائمة.');
    }

    private function postOne(array $data, User $user, ?string $savedAt): array
    {
        $uuid = $data['client_uuid'];
        if ($inv = SalesInvoice::where('client_uuid', $uuid)->first()) {
            OfflineSyncFailure::where('client_uuid', $uuid)->update(['resolved_at' => now()]);

            return ['status' => 'ok', 'number' => $inv->number, 'id' => $inv->id];
        }
        // قيم النموذج تصل نصوصاً من الجهاز؛ تُوحّد الأرقام كنصوص قبل التحقق
        array_walk_recursive($data, function (&$v) {
            if (is_int($v) || is_float($v)) {
                $v = (string) $v;
            }
        });
        try {
            $data = Validator::make($data, SalesController::rules())->validate();
            $data['services'] = array_values(array_filter($data['services'] ?? [], fn ($sv) => ($sv['amount'] ?? '') !== '' || ($sv['description'] ?? '') !== ''));
            if ($data['services'] && ! $user->can('sales.services')) {
                throw new AccountingException('ليست لديك صلاحية بيع الخدمات.');
            }
            if ($savedAt) {
                $data['notes'] = trim(($data['notes'] ?? '').' (بيع دون اتصال '.$savedAt.')');
            }
            $inv = app(SalesService::class)->post('pos', $data, $user);
            OfflineSyncFailure::where('client_uuid', $uuid)->update(['resolved_at' => now()]);
            AuditLog::record('offline.sync', "مزامنة فاتورة بيع دون اتصال {$inv->number}", $inv);

            return ['status' => 'ok', 'number' => $inv->number, 'id' => $inv->id];
        } catch (AccountingException|ValidationException $e) {
            $msg = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            OfflineSyncFailure::updateOrCreate(['client_uuid' => $uuid], ['user_id' => $user->id, 'payload' => $data, 'error' => mb_substr((string) $msg, 0, 500), 'resolved_at' => null]);

            return ['status' => 'failed', 'error' => $msg];
        }
    }
}
