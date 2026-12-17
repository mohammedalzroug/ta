{{-- قسم من قائمة مالية: عنوان القسم، حساباته، والمجموع --}}
@php $m = fn ($v) => amount(\App\Support\Money::fromMinor($v)); @endphp
<tr class="table-light"><td colspan="2" class="fw-semibold">{{ $sec['account']->name }}</td></tr>
@foreach ($sec['rows'] as $row)
    <tr><td class="ps-4">@can('reports.ledger')<a href="{{ route('reports.ledger', ['account_id' => $row['account']->id, 'from' => $from ?? null, 'to' => $to]) }}" class="text-decoration-none">{{ $row['account']->name }}</a>@else{{ $row['account']->name }}@endcan
        <span class="small text-muted">{{ $row['account']->code }}</span></td>
        <td class="num text-end {{ $row['amount'] < 0 ? 'text-danger' : '' }}">{{ $m($row['amount']) }}</td></tr>
@endforeach
@if ($sec['account']->is_group)<tr><td class="ps-4 text-muted">مجموع {{ $sec['account']->name }}</td><td class="num text-end fw-semibold border-top">{{ $m($sec['total']) }}</td></tr>@endif
