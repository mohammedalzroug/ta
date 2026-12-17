{{-- اختيار الفرع أو المستودع ضمن صلاحيات المستخدم --}}
@php $byBranch = $warehouses->groupBy('branch_id'); @endphp
<select class="form-select form-select-sm" name="scope">
    <option value="">{{ $byBranch->count() > 1 ? 'كل الفروع والمستودعات' : 'كل المستودعات' }}</option>
    @foreach ($byBranch as $bid => $ws)
        <optgroup label="{{ $ws->first()->branch->name }}">
            @if ($byBranch->count() > 1 || $ws->count() > 1)<option value="b{{ $bid }}" @selected($f['scope'] === 'b'.$bid)>كل مستودعات {{ $ws->first()->branch->name }}</option>@endif
            @foreach ($ws as $w)<option value="w{{ $w->id }}" @selected($f['scope'] === 'w'.$w->id)>{{ $w->name }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
