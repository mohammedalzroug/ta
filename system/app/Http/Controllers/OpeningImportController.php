<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Services\Accounting\OpeningEntryImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** القيد الافتتاحي من إكسل: قالب بدليل الحسابات ← رفع ← مراجعة ← ترحيل */
class OpeningImportController extends Controller
{
    public function create()
    {
        $year = FiscalYear::where('status', 'open')->orderBy('start_date')->first();

        return view('journal.opening-import', [
            'date' => $year?->start_date->toDateString() ?? now()->startOfYear()->toDateString(),
            'rate' => ExchangeRate::rateFor('USD', now()->toDateString()),
            'recent' => JournalEntry::where('source_type', 'opening')->latest('id')->limit(10)->get(),
            'diffAccounts' => app(OpeningEntryImportService::class)->diffAccounts(),
            'diffDefault' => app(OpeningEntryImportService::class)->defaultDiffAccount()->id,
        ]);
    }

    public function template(Request $request, OpeningEntryImportService $service)
    {
        $path = tempnam(sys_get_temp_dir(), 'ope').'.xlsx';
        $scope = in_array($request->query('scope'), ['all', 'assets'], true) ? $request->query('scope') : 'balance';
        $service->template($path, $scope);
        $name = ['all' => 'قيد-افتتاحي-كل-الحسابات.xlsx', 'assets' => 'قالب-الأصول-الثابتة.xlsx', 'balance' => 'قيد-افتتاحي.xlsx'][$scope];

        return response()->download($path, $name)->deleteFileAfterSend();
    }

    public function preview(Request $request, OpeningEntryImportService $service)
    {
        $data = $request->validate(['file' => 'required|file|max:10240|mimes:xlsx,csv,txt', 'entry_date' => 'required|date', 'rate' => 'nullable|numeric|min:0',
            'diff_account_id' => 'nullable|integer']);
        $diff = $service->diffAccounts()->firstWhere('id', (int) ($data['diff_account_id'] ?? 0)) ?? $service->defaultDiffAccount();
        $file = $request->file('file');
        $parsed = $service->parse($file->getRealPath(), $file->getClientOriginalExtension(), $data['rate'] ?? null);
        $parsed = $service->checkDates($parsed, $data['entry_date']);
        $token = Str::random(32);
        Cache::put("opening-import.{$request->user()->id}.{$token}", ['parsed' => $parsed, 'date' => $data['entry_date'], 'file' => $file->getClientOriginalName(), 'diff' => $diff->id], now()->addHour());

        return view('journal.opening-preview', ['p' => $parsed, 'token' => $token, 'date' => $data['entry_date'], 'file' => $file->getClientOriginalName(), 'diff' => $diff]);
    }

    public function store(Request $request, OpeningEntryImportService $service)
    {
        $key = "opening-import.{$request->user()->id}.".$request->input('token');
        $s = Cache::get($key);
        if (! $s) {
            return redirect()->route('opening-import.create')->withErrors(['file' => 'انتهت صلاحية المراجعة، ارفع الملف من جديد.']);
        }
        try {
            $entry = $service->import($s['parsed'], $s['date'], $s['file'], \App\Models\Account::find($s['diff'] ?? 0));
        } catch (\App\Exceptions\AccountingException $e) {
            // صفحة المراجعة لا تُفتح إلا بالرفع: نعود لشاشة الرفع مع سبب الرفض (لم يُرحَّل شيء)
            return redirect()->route('opening-import.create')->withInput(['entry_date' => $s['date']])
                ->withErrors(['accounting' => $e->getMessage().' — لم يُرحَّل شيء. صحّح ثم ارفع الملف من جديد.']);
        }
        Cache::forget($key);

        return redirect()->route('journal.show', $entry)->with('success', "تم ترحيل القيد الافتتاحي {$entry->number}.");
    }
}
