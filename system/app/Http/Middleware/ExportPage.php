<?php

namespace App\Http\Middleware;

use App\Services\Export\PageExporter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ?export=xlsx أو ?export=pdf على أي صفحة تقرير/فاتورة مسموحة:
 * تُنفَّذ الصفحة بصلاحيات المستخدم نفسها ثم تُحوَّل إلى ملف.
 */
class ExportPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $format = $request->query('export');
        if (! in_array($format, ['xlsx', 'pdf'], true) || ! $request->isMethod('GET')) {
            return $next($request);
        }
        if (! PageExporter::routeAllowed($request->route()?->getName())) {
            return $next($request);
        }
        // كل الصفحات (دفتر الأستاذ مثلاً يُقسَّم صفحات على الشاشة)
        $request->query->set('all', '1');
        $request->query->set('per_page', 'all');

        $response = $next($request);
        $type = (string) $response->headers->get('Content-Type');
        if ($response->getStatusCode() !== 200 || ($type && ! str_contains($type, 'text/html'))) {
            return $response;
        }
        $exporter = (new PageExporter)->load((string) $response->getContent());

        return $format === 'pdf' ? $exporter->pdf() : $exporter->xlsx();
    }
}
