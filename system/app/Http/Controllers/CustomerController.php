<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Services\Accounting\LedgerService;
use App\Services\Sales\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request, CustomerService $service)
    {
        $customers = Customer::with('account')->search($request->query('q'))
            ->when($request->query('currency'), fn ($q, $v) => $q->where('currency_code', $v))
            ->orderBy('name')->paginate(per_page(30))->withQueryString();
        $balances = $customers->getCollection()->mapWithKeys(fn ($c) => [$c->id => $service->balance($c)]);

        return view('sales.customers.index', compact('customers', 'balances'));
    }

    /** بحث سريع للعملاء (نقطة البيع) */
    public function search(Request $request, CustomerService $service)
    {
        return response()->json(Customer::active()->search($request->query('q'))->orderBy('name')->limit(15)->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'code' => $c->code, 'currency' => $c->currency_code,
                'balance' => $service->balance($c)['amount'], 'limit' => $c->credit_limit]));
    }

    public function create()
    {
        return view('sales.customers.form', ['customer' => new Customer]);
    }

    public function store(Request $request, CustomerService $service)
    {
        $customer = $service->create($this->validated($request, true));
        if ($request->wantsJson()) {
            return response()->json(['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone, 'currency' => $customer->currency_code, 'balance' => '0.000']);
        }

        return redirect()->route('customers.show', $customer)->with('success', "تم إضافة العميل {$customer->name} وفتح حسابه {$customer->account->code}.");
    }

    public function show(Request $request, Customer $customer, CustomerService $service, LedgerService $ledger)
    {
        $from = $request->query('from') ?: now()->subMonths(3)->startOfMonth()->toDateString();
        $to = $request->query('to') ?: now()->toDateString();

        return view('sales.customers.show', [
            'customer' => $customer->load('account'),
            'balance' => $service->balance($customer),
            'aging' => $service->aging($customer),
            'statement' => $ledger->ledger($customer->account, $from, $to),
            'from' => $from, 'to' => $to,
            'invoices' => SalesInvoice::with('lines.item')->where('customer_id', $customer->id)->allowedFor($request->user())
                ->orderByDesc('invoice_date')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function edit(Customer $customer)
    {
        return view('sales.customers.form', ['customer' => $customer]);
    }

    public function update(Request $request, Customer $customer, CustomerService $service)
    {
        $service->update($customer, $this->validated($request, false) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('customers.show', $customer)->with('success', 'تم حفظ بيانات العميل.');
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'currency_code' => $creating ? ['nullable', Rule::in(['LYD', 'USD'])] : 'nullable',
            'payment_days' => 'nullable|integer|min:0|max:365',
            'credit_limit' => 'nullable|numeric|min:0',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
            'opening_balance' => 'nullable|numeric',
            'opening_rate' => 'nullable|numeric|min:0',
            'opening_date' => 'nullable|date',
        ], [], ['phone' => 'رقم الهاتف', 'name' => 'اسم العميل']);
    }
}
