<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Printer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrinterController extends Controller
{
    public function index()
    {
        return view('settings.printers', ['printers' => Printer::with('branch')->orderBy('name')->get(), 'branches' => Branch::orderBy('id')->get(), 'edit' => new Printer(['type' => 'receipt80', 'documents' => ['receipt']])]);
    }

    public function edit(Printer $printer)
    {
        return view('settings.printers', ['printers' => Printer::with('branch')->orderBy('name')->get(), 'branches' => Branch::orderBy('id')->get(), 'edit' => $printer]);
    }

    public function store(Request $request)
    {
        $p = Printer::create($this->validated($request));
        AuditLog::record('printer.create', "تعريف الطابعة {$p->name}", $p);

        return redirect()->route('printers.index')->with('success', "تمت إضافة الطابعة {$p->name}.");
    }

    public function update(Request $request, Printer $printer)
    {
        $printer->update($this->validated($request));
        AuditLog::record('printer.update', "تعديل الطابعة {$printer->name}", $printer);

        return redirect()->route('printers.index')->with('success', 'تم حفظ الطابعة.');
    }

    public function destroy(Printer $printer)
    {
        AuditLog::record('printer.delete', "حذف الطابعة {$printer->name}", $printer);
        $printer->delete();

        return redirect()->route('printers.index')->with('success', 'تم حذف الطابعة.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'type' => ['required', Rule::in(array_keys(Printer::TYPES))],
            'label_width' => 'nullable|required_if:type,label|integer|min:20|max:120',
            'label_height' => 'nullable|required_if:type,label|integer|min:10|max:120',
            'documents' => 'nullable|array',
            'documents.*' => Rule::in(array_keys(Printer::DOCUMENTS)),
            'branch_id' => 'nullable|exists:branches,id',
            'notes' => 'nullable|string|max:255',
        ]);
        $data['documents'] = array_values($data['documents'] ?? []);
        $data['is_active'] = $request->boolean('is_active');
        if ($data['type'] !== 'label') {
            $data['label_width'] = $data['label_height'] = null;
        }

        return $data;
    }
}
