@props(['title'])
@php $exportable = \App\Services\Export\PageExporter::routeAllowed(request()->route()?->getName()); @endphp
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        @unless (request()->routeIs('dashboard'))
            <a href="{{ route('dashboard') }}" class="btn btn-light border no-print px-2" title="رجوع" aria-label="رجوع"
               onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) { history.back(); return false; }"><i class="bi bi-arrow-right"></i><span class="d-none d-sm-inline"> رجوع</span></a>
        @endunless
        <h1 class="page-title mb-0">{{ $title }}</h1>
    </div>
    <div class="d-flex gap-2 no-print">{{ $slot ?? '' }}
        @if ($exportable)
            <div class="dropdown">
                <button class="btn btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" title="تصدير"><i class="bi bi-download"></i> <span class="d-none d-sm-inline">تصدير</span></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}"><i class="bi bi-file-earmark-excel text-success"></i> Excel</a></li>
                    <li><a class="dropdown-item" href="{{ request()->fullUrlWithQuery(['export' => 'pdf', 'page' => null]) }}"><i class="bi bi-file-earmark-pdf text-danger"></i> PDF</a></li>
                    <li><a class="dropdown-item" target="_blank" href="{{ request()->fullUrlWithQuery(['export' => 'pdf', 'inline' => 1, 'page' => null]) }}"><i class="bi bi-eye"></i> عرض PDF</a></li>
                </ul>
            </div>
        @endif
    </div>
</div>
