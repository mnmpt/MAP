<div class="table-wrap" tabindex="0" role="region" aria-label="Tilapia fingerlings register">
    <table class="tilapia-register">
        <thead><tr>
            <th>Date</th><th>Barangay</th><th>Farmer</th>
            @if ($canWrite)<th>Gender</th>@endif
            <th>Fingerlings added</th><th>Deaths</th><th>Fingerlings sold</th>
            @if ($canWrite)<th>IPs</th><th>4Ps</th><th>PWD</th><th>OSY</th><th>Elderly</th>@endif
            <th>Area (ha)</th><th>Fingerlings received</th>
            @if ($canWrite)<th>Signature reference</th>@endif
            @if ($canManageRecords)<th>Action</th>@endif
        </tr></thead>
        <tbody>
            @forelse ($records as $entry)
                @php
                    $details = json_decode($entry->details, true);
                    $transaction = $details['transaction'] ?? null;
                    $canManageEntry = $canManageRecords && (int) $entry->user_id === (int) auth()->id();
                @endphp
                <tr id="sector-record-{{ $entry->id }}" data-record-id="{{ $entry->id }}">
                    <td>{{ $entry->record_date }}</td><td>{{ $details['area'] }}</td>
                    <th scope="row">
                        @if (isset($farmerProfileUrls[$entry->id]))
                            <a href="{{ $farmerProfileUrls[$entry->id] }}">{{ $details['name'] }}</a>
                        @else
                            {{ $details['name'] }}
                        @endif
                    </th>
                    @if ($canWrite)
                        <td>{{ $details['gender'] ?? '—' }}</td>
                    @endif
                    <td>{{ $transaction === 'Dispersal' ? number_format($details['quantity']) : 0 }}</td>
                    <td>{{ number_format($details['deaths'] ?? 0) }}</td>
                    <td>{{ $transaction === 'Sold' ? number_format($details['quantity']) : 0 }}</td>
                    @if ($canWrite)
                        @foreach (['ips', 'four_ps', 'pwd', 'osy', 'elderly'] as $flag)
                            <td>{{ $details[$flag] ?? '—' }}</td>
                        @endforeach
                    @endif
                    <td>{{ $details['hectares'] }}</td><td>{{ number_format($details['quantity']) }}</td>
                    @if ($canWrite)
                        <td>{{ $details['signature'] ?? '—' }}</td>
                    @endif
                    @if ($canManageRecords)
                        <td>@if ($canManageEntry)<div class="record-actions">
                            <button type="button" class="quiet" data-open="record-{{ $entry->id }}">Edit</button>
                            <form method="post" action="{{ route('records.destroy', ['sector' => 'fisheries', 'record' => $entry->id]) }}" data-record data-delete-record data-delete-record-id="{{ $entry->id }}" onsubmit="return confirm('Remove this record? This cannot be undone.')">
                                @csrf @method('DELETE')
                                <input type="hidden" name="record_id" value="{{ $entry->id }}">
                                <input type="hidden" name="name" value="{{ $details['name'] }}">
                                <button type="submit" class="quiet">Remove</button>
                            </form>
                        </div>@endif</td>
                    @endif
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ ($canWrite ? 15 : 8) + (int) $canManageRecords }}">No tilapia records found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
