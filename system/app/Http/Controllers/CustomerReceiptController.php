<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\ExchangeRate;
use App\Services\Sales\CustomerReceiptService;
use App\Services\Sales\CustomerService;
use App\Services\Purchasing\TreasuryService;
use Illuminate\Http\Request;

class CustomerReceiptController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->allowedBranchIds();
        $receipts = CustomerReceipt::with(['customer', 'account'])
            ->when($ids, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $ids)))
            ->when($request->query('customer_id'), fn ($q, $v) => $q->where('customer_id', $v))
            ->orderByDesc('receipt_date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        return view('sales.receipts.index', compact('receipts'));
    }

    public function create(Request $request, TreasuryService $treasury, CustomerService $customers)
    {
        $user = $request->user();
        $selected = $request->query('customer_id') ? Customer::find($request->query('customer_id')) : null;

        return view('sales.receipts.create', [
            'customers' => Customer::active()->orderBy('name')->get(),
            'selected' => $selected,
            'balance' => $selected ? $customers->balance($selected) : null,
            'lydAccounts' => $treasury->moneyAccounts($user, 'LYD'),
            'usdAccounts' => $user->can('currency.exchange') ? $treasury->moneyAccounts($user, 'USD') : collect(),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
        ]);
    }

    public function store(Request $request, CustomerReceiptService $service)
    {
        $data = $request->validate([
            'receipt_date' => 'required|date',
            'customer_id' => 'required|integer',
            'account_id' => 'required|integer',
            'amount' => 'required|numeric|gt:0',
            'fx_rate' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);
        $r = $service->receive($data, $request->user());

        return redirect()->route('customer-receipts.show', $r)->with('success', "تم تسجيل القبض {$r->number}.");
    }

    public function show(Request $request, CustomerReceipt $receipt)
    {
        $ids = $request->user()->allowedBranchIds();
        abort_if($ids && $receipt->branch_id && ! in_array($receipt->branch_id, $ids, true), 403);

        return view('sales.receipts.show', ['r' => $receipt->load('customer', 'account', 'journalEntry', 'creator')]);
    }
}
