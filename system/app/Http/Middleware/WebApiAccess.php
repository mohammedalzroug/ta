<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * حماية واجهة الموقع الإلكتروني: مفعّلة من الإعدادات، ومفتاح سري في الترويسة X-Api-Key (أو ?key=)،
 * وترويسات CORS للمواقع المسموح لها.
 */
class WebApiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $request->isMethod('OPTIONS') ? response('', 204) : $this->guard($request, $next);

        return $this->cors($request, $response);
    }

    private function guard(Request $request, Closure $next): Response
    {
        if (setting('web_api_enabled', '0') !== '1') {
            return response()->json(['error' => 'disabled', 'message' => 'الربط مع الموقع غير مفعّل.'], 503);
        }
        $key = (string) setting('web_api_key', '');
        $given = (string) ($request->header('X-Api-Key') ?: $request->query('key', ''));
        if ($key === '' || ! hash_equals($key, $given)) {
            return response()->json(['error' => 'unauthorized', 'message' => 'مفتاح الربط غير صحيح.'], 401);
        }

        return $next($request);
    }

    private function cors(Request $request, Response $response): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = array_filter(array_map('trim', explode(',', (string) setting('web_api_origins', ''))));
        if ($origin && (! $allowed || in_array(rtrim($origin, '/'), array_map(fn ($o) => rtrim($o, '/'), $allowed), true))) {
            $response->headers->set('Access-Control-Allow-Origin', $allowed ? $origin : '*');
            $response->headers->set('Vary', 'Origin');
            $response->headers->set('Access-Control-Allow-Headers', 'X-Api-Key, Content-Type, Accept');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }

        return $response;
    }
}
