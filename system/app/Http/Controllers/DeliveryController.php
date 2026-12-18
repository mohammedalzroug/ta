<?php

namespace App\Http\Controllers;

use App\Models\DeliveryCompany;
use App\Models\DeliveryOrder;
use App\Models\DeliverySettlement;
use App\Services\Purchasing\TreasuryService;
use App\Services\Sales\DeliveryService;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $q = DeliveryOrder::with('invoice', 'company')->allowedFor($user)
            ->when($request->query('company'), fn ($w, $v) => $w->where('delivery_company_id', $v))
            ->when($request->query('status', 'open'), fn ($w, $v) => $v === 'open' ? $w->whereIn('status', ['pending', 'delivered']) : ($v === 'all' ? $w : $w->where('status', $v)))
            ->when(trim((string) $request->query('q')), fn ($w, $v) => $w->where(fn ($x) => $x->where('recipient_name', 'like', "%{$v}%")
                ->orWhere('recipient_phone', 'like', "%{$v}%")->orWhere('tracking', 'like', "%{$v}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('number', 'like', "%{$v}%"))));
        $totals = (clone $q)->reorder()->selectRaw('COUNT(*) n, COALESCE(SUM(amount),0) amount')->first();

        return view('sales.delivery.index', [
            'orders' => $q->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'delivered' THEN 1 ELSE 2 END")->orderByDesc('id')->paginate(per_page(40))->withQueryString(),
            'companies' => DeliveryCompany::orderBy('name')->get(),
            'totals' => $totals,
        ]);
    }

    public function delivered(Request $request, DeliveryOrder $order, DeliveryService $service)
    {
        $this->authorizeOrder($request, $order);
        $service->markDelivered($order, $request->user());

        return back()->with('success', "تم تسجيل وصول طلبية الفاتورة {$order->invoice->number}.");
    }

    public function returnOrder(Request $request, DeliveryOrder $order, DeliveryService $service)
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['notes' => 'nullable|string|max:200']);
        $service->returnOrder($order, $data, $request->user());

        return back()->with('success', "تم إرجاع طلبية الفاتورة {$order->invoice->number} للمخزون وقُيّدت لصالح {$order->company->name}.");
    }

    public function companies()
    {
        $companies = DeliveryCompany::with('account')->orderBy('name')->get();
        $open = DeliveryOrder::whereIn('status', ['pending', 'delivered'])->selectRaw('delivery_company_id, COUNT(*) n, SUM(amount) amount')
            ->groupBy('delivery_company_id')->get()->keyBy('delivery_company_id');

        return view('sales.delivery.companies', compact('companies', 'open'));
    }

    public function storeCompany(Request $request, DeliveryService $service)
    {
        $service->saveCompany($this->companyData($request));

        return back()->with('success', 'تمت إضافة شركة التوصيل وفُتح حسابها في دليل الحسابات.');
    }

    public function updateCompany(Request $request, DeliveryCompany $company, DeliveryService $service)
    {
        $service->saveCompany($this->companyData($request), $company);

        return back()->with('success', 'تم حفظ شركة التوصيل.');
    }

    /** تحصيل مبالغ الطلبيات من شركة التوصيل */
    public function collect(Request $request, TreasuryService $treasury)
    {
        $companies = DeliveryCompany::orderBy('name')->get();
        $company = $companies->firstWhere('id', (int) $request->query('company')) ?? $companies->first();
        $orders = $company ? DeliveryOrder::with('invoice')->allowedFor($request->user())->where('delivery_company_id', $company->id)
            ->whereIn('status', ['pending', 'delivered'])->orderBy('id')->get() : collect();

        return view('sales.delivery.collect', [
            'companies' => $companies, 'company' => $company, 'orders' => $orders,
            'money' => $treasury->moneyAccounts($request->user(), 'LYD'),
            'balance' => $company ? \App\Support\Money::fromMinor($treasury->balance($company->account)['base']) : null,
            'settlements' => DeliverySettlement::with('company', 'account')->latest('id')->limit(10)->get(),
        ]);
    }

    public function settle(Request $request, DeliveryCompany $company, DeliveryService $service)
    {
        $data = $request->validate([
            'settle_date' => 'required|date', 'account_id' => 'required|integer', 'notes' => 'nullable|string|max:255',
            'orders' => 'required|array', 'orders.*.selected' => 'nullable', 'orders.*.fee' => 'nullable|numeric|min:0',
        ]);
        $s = $service->settle($company, $data, $request->user());

        return redirect()->route('delivery.settlements.show', $s)->with('success', "تم تحصيل {$s->number}: ".money($s->net).' صافي.');
    }

    public function settlement(DeliverySettlement $settlement)
    {
        return view('sales.delivery.settlement', ['s' => $settlement->load('company', 'account', 'orders.invoice', 'journalEntry', 'creator')]);
    }

    private function companyData(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'default_fee' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    private function authorizeOrder(Request $request, DeliveryOrder $order): void
    {
        $ids = $request->user()->allowedBranchIds();
        abort_if($ids && ! in_array($order->branch_id, $ids, true), 403);
    }
}
