<?php

namespace App\Http\Controllers;

use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Services\Accounting\LedgerService;
use App\Services\Purchasing\SupplierService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request, SupplierService $service)
    {
        $suppliers = Supplier::with('account')->search($request->query('q'))
            ->when($request->query('currency'), fn ($q, $v) => $q->where('currency_code', $v))
            ->orderBy('name')->paginate(per_page(30))->withQueryString();
        $balances = $suppliers->getCollection()->mapWithKeys(fn ($s) => [$s->id => $service->balance($s)]);

        return view('purchasing.suppliers.index', compact('suppliers', 'balances'));
    }

    public function create()
    {
        return view('purchasing.suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(Request $request, SupplierService $service)
    {
        $data = $this->validated($request, true);
        $supplier = $service->create($data);

        return redirect()->route('suppliers.show', $supplier)->with('success', "تم إضافة المورد {$supplier->name} وفتح حسابه {$supplier->account->code}.");
    }

    public function show(Request $request, Supplier $supplier, SupplierService $service, LedgerService $ledger)
    {
        $from = $request->query('from') ?: now()->subMonths(3)->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();

        return view('purchasing.suppliers.show', [
            'supplier' => $supplier->load('account'),
            'balance' => $service->balance($supplier),
            'aging' => $service->aging($supplier),
            'statement' => $ledger->ledger($supplier->account, $from, $to),
            'from' => $from, 'to' => $to,
            'invoices' => PurchaseInvoice::where('supplier_id', $supplier->id)->allowedFor(auth()->user())->orderByDesc('invoice_date')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function edit(Supplier $supplier)
    {
        return view('purchasing.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier, SupplierService $service)
    {
        $service->update($supplier, $this->validated($request, false) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('suppliers.show', $supplier)->with('success', 'تم حفظ بيانات المورد.');
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'currency_code' => $creating ? ['required', Rule::in(['LYD', 'USD'])] : 'nullable',
            'payment_days' => 'nullable|integer|min:0|max:365',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
            'opening_balance' => 'nullable|numeric',
            'opening_rate' => 'nullable|numeric|min:0',
            'opening_date' => 'nullable|date',
        ], [], ['phone' => 'رقم الهاتف', 'name' => 'اسم المورد']);
    }
}
