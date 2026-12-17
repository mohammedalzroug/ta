<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\SupplierService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class SupplierPaymentController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->allowedBranchIds();
        $payments = SupplierPayment::with(['supplier', 'payAccount'])
            ->when($ids, fn ($q) => $q->whereIn('branch_id', $ids))
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('purchasing.payments.index', compact('payments'));
    }

    public function create(Request $request, TreasuryService $treasury, SupplierService $suppliers)
    {
        $user = $request->user();
        $selected = Supplier::find($request->query('supplier_id'));

        return view('purchasing.payments.create', [
            'suppliers' => Supplier::active()->orderBy('name')->get(),
            'selected' => $selected,
            'balance' => $selected ? $suppliers->balance($selected) : null,
            'lydAccounts' => $treasury->moneyAccounts($user, 'LYD'),
            'usdAccounts' => $treasury->moneyAccounts($user, 'USD')->map(fn ($a) => $a->setAttribute('usd_balance', $treasury->balance($a)['fx'] / 1000)->setAttribute('avg_rate', $treasury->averageRate($a))),
        ]);
    }

    public function store(Request $request, SupplierPaymentService $service)
    {
        $data = $request->validate([
            'payment_date' => 'required|date', 'supplier_id' => 'required|integer', 'pay_account_id' => 'required|integer',
            'amount' => 'required|string|max:30', 'notes' => 'nullable|string|max:500',
        ]);
        $supplier = Supplier::findOrFail($data['supplier_id']);
        if ($supplier->isForeign()) {
            abort_unless($request->user()->can('currency.exchange'), 403, 'السداد من خزنة الدولار يحتاج صلاحية خزنة الدولار.');
        }
        $payment = $service->pay($data, $request->user());

        return redirect()->route('supplier-payments.show', $payment)->with('success', "تم تسجيل السداد {$payment->number}.");
    }

    public function show(SupplierPayment $payment)
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && $payment->branch_id && ! in_array($payment->branch_id, $ids, true), 403);

        return view('purchasing.payments.show', ['payment' => $payment->load('supplier', 'payAccount', 'journalEntry', 'creator')]);
    }
}
