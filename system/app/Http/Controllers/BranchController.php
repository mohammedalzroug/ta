<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Services\Accounting\AccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index()
    {
        return view('branches.index', ['branches' => Branch::withCount('users')->orderBy('code')->get()]);
    }

    public function create()
    {
        return view('branches.form', ['branch' => new Branch(['is_active' => true])]);
    }

    public function store(Request $request, AccountService $accounts)
    {
        $data = $this->validated($request);
        $branch = DB::transaction(function () use ($data, $accounts) {
            $branch = Branch::create($data);
            $accounts->ensureBranchAccounts($branch);
            \App\Models\Warehouse::ensureDefaultFor($branch);
            AuditLog::record('branch.create', "إضافة الفرع {$branch->name}", $branch);

            return $branch;
        });

        return redirect()->route('branches.index')->with('success', "تمت إضافة الفرع {$branch->name} وإنشاء صندوقه ومخزونه في دليل الحسابات ومستودعه الافتراضي.");
    }

    public function edit(Branch $branch)
    {
        return view('branches.form', compact('branch'));
    }

    public function update(Request $request, Branch $branch, AccountService $accounts)
    {
        $branch->update($this->validated($request, $branch));
        $accounts->ensureBranchAccounts($branch);
        AuditLog::record('branch.update', "تعديل الفرع {$branch->name}", $branch);

        return redirect()->route('branches.index')->with('success', 'تم حفظ الفرع.');
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('branches')->ignore($branch)],
            'name' => 'required|string|max:100',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
