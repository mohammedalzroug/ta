@props(['title'])
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="page-title">{{ $title }}</h1>
    <div class="d-flex gap-2 no-print">{{ $slot ?? '' }}</div>
</div>
