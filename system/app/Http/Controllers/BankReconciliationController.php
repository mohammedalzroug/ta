<?php

namespace App\Http\Controllers;

use App\Models\BankReconciliation;
use App\Services\Finance\BankReconciliationService;
use Illuminate\Http\Request;

class BankReconciliationController extends Controller
{
    public function index(Request $request, BankReconciliationService $service)
    {
        $banks = $service->banks($request->user());

        return view('finance.bank-recs.index', [
            'banks' => $banks,
            'recs' => BankReconciliation::with('account')->whereIn('account_id', $banks->pluck('id'))->orderByDesc('statement_date')->orderByDesc('id')->paginate(per_page(20)),
        ]);
    }

    public function store(Request $request, BankReconciliationService $service)
    {
        $data = $request->validate(['account_id' => 'required|integer', 'statement_date' => 'required|date', 'statement_balance' => 'required|numeric', 'notes' => 'nullable|string|max:255']);
        $rec = $service->start($data, $request->user());

        return redirect()->route('bank-recs.show', $rec);
    }

    public function show(Request $request, BankReconciliation $rec, BankReconciliationService $service)
    {
        abort_unless($service->banks($request->user())->contains('id', $rec->account_id), 403);

        return view('finance.bank-recs.show', ['rec' => $rec->load('account'), 't' => $service->totals($rec)]);
    }

    public function update(Request $request, BankReconciliation $rec, BankReconciliationService $service)
    {
        abort_unless($service->banks($request->user())->contains('id', $rec->account_id), 403);
        $service->mark($rec, (array) $request->input('lines', []));
        if ($request->input('action') === 'complete') {
            $service->complete($rec, $request->user());

            return redirect()->route('bank-recs.show', $rec)->with('success', 'اكتملت المطابقة: رصيد الكشف يساوي الرصيد المطابق.');
        }

        return back()->with('success', 'تم حفظ التعليم.');
    }

    public function destroy(Request $request, BankReconciliation $rec, BankReconciliationService $service)
    {
        abort_unless($service->banks($request->user())->contains('id', $rec->account_id), 403);
        $service->delete($rec);

        return redirect()->route('bank-recs.index')->with('success', 'تم حذف المطابقة.');
    }
}
