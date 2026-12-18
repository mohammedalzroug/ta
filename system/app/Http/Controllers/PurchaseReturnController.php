<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseReturnService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class PurchaseReturnController extends Controller
{
    public function index(Request $request)
    {
        $returns = PurchaseReturn::with(['supplier', 'invoice'])->allowedFor($request->user())
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"))
            ->orderByDesc('return_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('purchasing.returns.index', ['returns' => $returns]);
    }

    /** مردود حر، أو من فاتورة (?invoice=رقم الفاتورة أو معرّفها) */
    public function create(Request $request, TreasuryService $treasury)
    {
        $user = $request->user();
        $preload = null;
        if ($ref = $request->query('invoice') ?: $request->old('purchase_invoice_id')) {
            $inv = $this->findInvoice((string) $ref, $request, byId: true);
            abort_unless($inv && $inv->canReturn(), 404);
            $preload = $this->payload($inv);
        }

        return view('returns.form', [
            'side' => 'purchase',
            'title' => 'مردود مشتريات',
            'action' => route('purchase-returns.store'),
            'lookupUrl' => route('purchase-returns.lookup'),
            'parties' => Supplier::active()->orderBy('name')->get(['id', 'name', 'phone', 'currency_code']),
            'warehouses' => Warehouse::active()->allowedFor($user)->with('branch')->orderBy('branch_id')->get(),
            'moneyAccounts' => $treasury->moneyAccounts($user, 'LYD'),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'preload' => $preload,
        ]);
    }

    public function lookup(Request $request)
    {
        $inv = $this->findInvoice((string) $request->query('number'), $request);
        if (! $inv) {
            return response()->json(['message' => 'لا توجد فاتورة مشتريات بهذا الرقم ضمن صلاحياتك.'], 404);
        }
        if (! $inv->canReturn()) {
            return response()->json(['message' => $inv->inTransit() ? 'البضاعة ما زالت في الطريق.' : 'لا يمكن عمل مردود على هذه الفاتورة.'], 422);
        }

        return response()->json($this->payload($inv));
    }

    public function store(Request $request, PurchaseReturnService $service)
    {
        $data = $request->validate([
            'return_date' => 'required|date',
            'purchase_invoice_id' => 'nullable|integer',
            'supplier_id' => 'nullable|integer',
            'warehouse_id' => 'required|integer',
            'refund_type' => 'required|in:supplier,cash',
            'refund_account_id' => 'nullable|integer',
            'fx_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'nullable|integer',
            'lines.*.invoice_line_id' => 'nullable|integer',
            'lines.*.qty' => 'nullable',
            'lines.*.unit_price' => 'nullable|string|max:30',
            'lines.*.imei' => 'nullable|string|max:1000',
        ]);
        $ret = $service->post($data, $request->user());

        return redirect()->route('purchase-returns.show', $ret)->with('success', "تم ترحيل مردود المشتريات {$ret->number}.");
    }

    public function show(PurchaseReturn $return)
    {
        $this->authorizeBranch($return->branch_id);

        return view('purchasing.returns.show', ['ret' => $return->load('lines.item', 'invoice', 'supplier', 'warehouse', 'refundAccount', 'journalEntry', 'creator')]);
    }

    public function cancel(Request $request, PurchaseInvoice $purchase, PurchaseService $service)
    {
        $this->authorizeBranch($purchase->branch_id);
        $data = $request->validate(['cancel_date' => 'required|date', 'reason' => 'required|string|max:300']);
        $service->cancelImport($purchase, $data, $request->user());

        return redirect()->route('purchases.show', $purchase)->with('success', "تم إلغاء فاتورة الاستيراد {$purchase->number} وعكس قيودها.");
    }

    private function findInvoice(string $ref, Request $request, bool $byId = false): ?PurchaseInvoice
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }
        $q = PurchaseInvoice::with('lines.item', 'supplier')->allowedFor($request->user());

        if ($byId) {
            return ctype_digit($ref) ? (clone $q)->whereKey((int) $ref)->first() : null;
        }

        return (clone $q)->where('number', $ref)->first()
            ?? (clone $q)->where('supplier_ref', $ref)->latest('id')->first()
            ?? (clone $q)->where('number', 'like', '%'.$ref)->latest('id')->first();
    }

    private function payload(PurchaseInvoice $inv): array
    {
        $returned = $inv->returnedQty();

        return [
            'id' => $inv->id, 'number' => $inv->number, 'date' => $inv->invoice_date->toDateString(), 'party_id' => $inv->supplier_id,
            'party_name' => $inv->partyName(), 'currency' => $inv->currency_code, 'fx_rate' => $inv->fx_rate, 'warehouse_id' => $inv->warehouse_id,
            'cash' => $inv->payment_type === 'cash', 'pay_account_id' => $inv->pay_account_id,
            'lines' => $inv->lines->map(fn ($l) => [
                'invoice_line_id' => $l->id, 'item_id' => $l->item_id, 'name' => $l->item->name, 'code' => $l->item->code, 'track_imei' => $l->item->track_imei,
                'sold' => $l->qty, 'available' => $l->qty - ($returned[$l->id] ?? 0), 'unit_price' => $l->unit_price, 'imei' => $l->imei,
            ])->values(),
        ];
    }

    private function authorizeBranch(int $branchId): void
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && ! in_array($branchId, $ids, true), 403);
    }
}
