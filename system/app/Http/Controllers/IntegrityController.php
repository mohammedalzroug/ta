<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Accounting\IntegrityChecker;

/** فحص سلامة المنظومة على البيانات الحقيقية في أي وقت */
class IntegrityController extends Controller
{
    public function index(IntegrityChecker $checker)
    {
        $t = microtime(true);
        $results = $checker->run();
        $ms = (int) round((microtime(true) - $t) * 1000);
        AuditLog::record('integrity.run', 'فحص سلامة المنظومة: '.($checker->passed() ? 'سليمة' : 'توجد ملاحظات'));

        return view('integrity.index', [
            'results' => $results, 'ms' => $ms, 'ok' => $checker->passed(),
            'counts' => [
                'القيود' => \App\Models\JournalEntry::count(), 'سطور القيود' => \App\Models\JournalLine::count(),
                'فواتير المبيعات' => \App\Models\SalesInvoice::count(), 'فواتير المشتريات' => \App\Models\PurchaseInvoice::count(),
                'حركات المخزون' => \App\Models\StockMovement::count(), 'الورديات' => \App\Models\Shift::count(),
            ],
        ]);
    }
}
