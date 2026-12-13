@php
    $varieties = $modules['corn'][4];
@endphp
<div class="table-wrap" tabindex="0" role="region" aria-label="Monthly corn planting table">
    <table class="corn-report">
        <thead>
            <tr>
                @foreach (['AT', 'No.', 'Barangay', 'Farmer', 'Gender', 'Association'] as $heading)
                    <th rowspan="2" scope="col">{{ $heading }}</th>
                @endforeach
                @foreach ([...array_values($varieties), 'All varieties'] as $heading)
                    <th colspan="3">{{ $heading }}</th>
                @endforeach
                @if ($canManageRecords)<th rowspan="2" scope="col">Action</th>@endif
            </tr>
            <tr>
                @foreach (range(1, count($varieties) + 1) as $group)
                    <th scope="col">Yellow</th><th scope="col">White</th><th scope="col">Total</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $entry)
                @php
                    $details = json_decode($entry->details, true);
                    $canManageEntry = $canManageRecords && (int) $entry->user_id === (int) auth()->id();
                    $areas = [];
                    foreach ($varieties as $key => $label) {
                        $areas[$key] = ['yellow' => (float) ($details[$key.'_yellow'] ?? 0), 'white' => (float) ($details[$key.'_white'] ?? 0)];
                    }
                @endphp
                <tr id="sector-record-{{ $entry->id }}" data-record-id="{{ $entry->id }}">
                    <td>{{ $details['technician'] }}</td>
                    <td>{{ $records->firstItem() + $loop->index }}</td>
                    <td>{{ $details['area'] }}</td>
                    <th scope="row">
                        @if (isset($farmerProfileUrls[$entry->id]))
                            <a href="{{ $farmerProfileUrls[$entry->id] }}">{{ $details['name'] }}</a>
                        @else
                            {{ $details['name'] }}
                        @endif
                    </th>
                    <td>{{ $details['gender'] ?? '—' }}</td>
                    <td>{{ $details['association'] ?? '—' }}</td>
                    @include('agriculture-corn-areas', ['areas' => $areas])
                    @if ($canManageRecords)<td>@if ($canManageEntry)<div class="record-actions">
                        <button type="button" class="quiet" data-open="record-{{ $entry->id }}">Edit</button>
                        <form method="post" action="{{ route('records.destroy', ['sector' => 'corn', 'record' => $entry->id]) }}" data-record data-delete-record data-delete-record-id="{{ $entry->id }}" onsubmit="return confirm('Remove this record? This cannot be undone.')">
                            @csrf @method('DELETE')
                            <input type="hidden" name="record_id" value="{{ $entry->id }}">
                            <input type="hidden" name="name" value="{{ $details['name'] }}">
                            <button type="submit" class="quiet">Remove</button>
                        </form>
                    </div>@endif</td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ 24 + (int) $canManageRecords }}" class="empty">No planting records found for this month.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6" scope="row">{{ $search === '' ? 'Monthly totals (ha)' : 'Filtered totals (ha)' }}</th>
                @include('agriculture-corn-areas', ['areas' => $plantingTotals])
                @if ($canManageRecords)<td></td>@endif
            </tr>
        </tfoot>
    </table>
</div>
