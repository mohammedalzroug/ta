<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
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
            ->orderByDesc('return_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('purchasing.returns.index', ['returns' => $returns]);
    }

    public function create(Request $request, PurchaseInvoice $purchase, TreasuryService $treasury)
    {
        $this->authorizeBranch($purchase->branch_id);
        abort_unless($purchase->canReturn(), 404);

        return view('purchasing.returns.create', [
            'inv' => $purchase->load('lines.item', 'supplier', 'warehouse'),
            'returned' => $purchase->returnedQty(),
            'moneyAccounts' => $treasury->moneyAccounts($request->user(), 'LYD'),
        ]);
    }

    public function store(Request $request, PurchaseInvoice $purchase, PurchaseReturnService $service)
    {
        $this->authorizeBranch($purchase->branch_id);
        $data = $request->validate([
            'return_date' => 'required|date',
            'refund_type' => 'required|in:supplier,cash',
            'refund_account_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
            'lines' => 'required|array',
            'lines.*.qty' => 'nullable',
            'lines.*.imei' => 'nullable|string|max:1000',
        ]);
        $ret = $service->post($purchase, $data, $request->user());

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

    private function authorizeBranch(int $branchId): void
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && ! in_array($branchId, $ids, true), 403);
    }
}
