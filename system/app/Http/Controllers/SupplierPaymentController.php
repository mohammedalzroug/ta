<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Purchasing\SupplierPaymentService;
use App\Services\Purchasing\SupplierService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierPaymentController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->allowedBranchIds();
        $payments = SupplierPayment::with(['supplier', 'payAccount'])
            ->when($ids, fn ($q) => $q->whereIn('branch_id', $ids))
            ->when($request->query('supplier_id'), fn ($q, $v) => $q->where('supplier_id', $v))
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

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
            'bankIds' => $treasury->bankAccountIds(),
            'usdAccounts' => $treasury->moneyAccounts($user, 'USD')->map(fn ($a) => $a->setAttribute('usd_balance', $treasury->balance($a)['fx'] / 1000)->setAttribute('avg_rate', $treasury->averageRate($a))),
        ]);
    }

    public function store(Request $request, SupplierPaymentService $service)
    {
        $data = $request->validate([
            'payment_date' => 'required|date', 'supplier_id' => 'required|integer', 'pay_account_id' => 'nullable|integer',
            'amount' => 'nullable|string|max:30', 'notes' => 'nullable|string|max:500',
            'method' => 'nullable|in:cash,card,transfer', 'reference' => 'nullable|string|max:100',
            'payments' => 'nullable|array|max:6',
            'payments.*.method' => 'nullable|in:cash,card,transfer', 'payments.*.account_id' => 'nullable|integer',
            'payments.*.amount' => 'nullable|string|max:30', 'payments.*.reference' => 'nullable|string|max:100',
        ]);
        $supplier = Supplier::findOrFail($data['supplier_id']);
        if ($supplier->isForeign()) {
            abort_unless($request->user()->can('currency.exchange'), 403, 'السداد من خزنة الدولار يحتاج صلاحية خزنة الدولار.');
        }
        // دفع متعدد (مورد بالدينار): كل صف سند سداد مستقل — نقداً من صندوق، أو بطاقة/تحويل من مصرف
        $rows = $supplier->isForeign() ? [] : array_values(array_filter($data['payments'] ?? [], fn ($r) => filled($r['account_id'] ?? null) && filled($r['amount'] ?? null)));
        if (! $rows) {
            $rows = [['method' => $data['method'] ?? null, 'account_id' => $data['pay_account_id'] ?? null, 'amount' => $data['amount'] ?? null, 'reference' => $data['reference'] ?? null]];
        }
        $payments = DB::transaction(fn () => array_map(fn ($r) => $service->pay([
            'payment_date' => $data['payment_date'], 'supplier_id' => $supplier->id, 'notes' => $data['notes'] ?? null,
            'method' => $r['method'] ?? null, 'pay_account_id' => $r['account_id'] ?? null, 'amount' => $r['amount'] ?? null, 'reference' => $r['reference'] ?? null,
        ], $request->user()), $rows));

        if (count($payments) > 1) {
            return redirect()->route('suppliers.show', $supplier)->with('success', 'تم تسجيل السداد: '.collect($payments)->map(fn ($p) => "{$p->number} ({$p->methodLabel()} ".money($p->amount).')')->join('، ').'.');
        }

        return redirect()->route('supplier-payments.show', $payments[0])->with('success', "تم تسجيل السداد {$payments[0]->number}.");
    }

    public function show(SupplierPayment $payment)
    {
        $ids = auth()->user()->allowedBranchIds();
        abort_if($ids && $payment->branch_id && ! in_array($payment->branch_id, $ids, true), 403);

        return view('purchasing.payments.show', ['payment' => $payment->load('supplier', 'payAccount', 'journalEntry', 'creator')]);
    }
}
