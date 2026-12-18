<?php

// ترويسات CORS لواجهة الموقع الإلكتروني تُضاف من App\Http\Middleware\WebApiAccess
// حسب «عناوين المواقع المسموح لها» في إعدادات الربط، لذلك لا تُطبَّق هنا على أي مسار.
return [
    'paths' => [],
    'allowed_methods' => ['GET', 'OPTIONS'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['X-Api-Key', 'Content-Type', 'Accept'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
