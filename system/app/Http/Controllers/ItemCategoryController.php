<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ItemCategory;
use Illuminate\Http\Request;

class ItemCategoryController extends Controller
{
    public function index()
    {
        return view('inventory.categories', ['categories' => ItemCategory::withCount('items')->orderBy('sort')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:item_categories,name', 'sort' => 'nullable|integer|min:0']);
        $cat = ItemCategory::create($data + ['sort' => 0]);
        AuditLog::record('category.create', "إضافة القسم {$cat->name}", $cat);

        return back()->with('success', "تمت إضافة القسم {$cat->name}.");
    }

    public function update(Request $request, ItemCategory $category)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:item_categories,name,'.$category->id,
            'sort' => 'nullable|integer|min:0',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $category->update($data + ['sort' => 0]);
        AuditLog::record('category.update', "تعديل القسم {$category->name}", $category);

        return back()->with('success', 'تم حفظ القسم.');
    }
}
