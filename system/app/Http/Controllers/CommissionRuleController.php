<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CommissionRule;
use App\Models\ItemCategory;
use Illuminate\Http\Request;

class CommissionRuleController extends Controller
{
    public function index()
    {
        return view('staff.commissions', ['rules' => CommissionRule::orderByDesc('is_active')->orderBy('name')->get(),
            'categories' => ItemCategory::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        $rule = CommissionRule::create($this->validated($request));
        AuditLog::record('commission.create', "قاعدة عمولة {$rule->name}", $rule);

        return back()->with('success', 'تمت إضافة قاعدة العمولة.');
    }

    public function update(Request $request, CommissionRule $rule)
    {
        $rule->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('commission.update', "تعديل قاعدة عمولة {$rule->name}", $rule);

        return back()->with('success', 'تم حفظ قاعدة العمولة.');
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:100',
            'category_ids' => 'required|array|min:1',
            'category_ids.*' => 'integer|exists:item_categories,id',
            'daily_target' => 'nullable|numeric|min:0',
            'rate' => 'required|numeric|gt:0|max:100',
            'basis' => 'required|in:all,excess',
        ]);
        $d['category_ids'] = array_map('intval', $d['category_ids']);
        $d['daily_target'] = $d['daily_target'] ?? 0;

        return $d;
    }
}
