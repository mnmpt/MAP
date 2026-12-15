<div class="table-wrap" tabindex="0" role="region" aria-label="Fisheries and Tilapia Dispersal records">
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Farmer</th>
                <th>Barangay / area served</th>
                <th>Species</th>
                <th>Transaction</th>
                <th>Fingerlings distributed</th>
                <th>Fingerlings sold</th>
                <th>Fingerlings loaded</th>
                <th>Deaths</th>
                <th>Farm area (ha)</th>
                @if ($canWrite)
                    <th>Gender</th>
                    <th>IPs</th>
                    <th>4Ps</th>
                    <th>PWD</th>
                    <th>OSY</th>
                    <th>Elderly</th>
                    <th>Signature reference</th>
                @endif
                @if ($canManageRecords)<th>Action</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $entry)
                @php
                    $details = json_decode($entry->details, true);
                    $isTilapia = strcasecmp($details['species'] ?? '', 'Tilapia') === 0;
                    $transaction = $details['transaction'] ?? 'Dispersal';
                    $canManageEntry = $canManageRecords && (int) $entry->user_id === (int) auth()->id();
                @endphp
                <tr id="sector-record-{{ $entry->id }}" data-record-id="{{ $entry->id }}">
                    <td>{{ $entry->record_date }}</td>
                    <td>
                        @if (isset($farmerProfileUrls[$entry->id]))
                            <a href="{{ $farmerProfileUrls[$entry->id] }}">{{ $details['name'] ?? '' }}</a>
                        @else
                            {{ $details['name'] ?? '' }}
                        @endif
                    </td>
                    <td>{{ $details['area'] ?? '' }}</td>
                    <td>{{ $details['species'] ?? '' }}</td>
                    <td>{{ $isTilapia ? $transaction : '' }}</td>
                    <td>{{ $transaction === 'Dispersal' ? number_format((float) ($details['quantity'] ?? 0)) : '' }}</td>
                    <td>{{ $transaction === 'Sold' ? number_format((float) ($details['quantity'] ?? 0)) : '' }}</td>
                    <td>{{ isset($details['fingerlings_loaded']) ? number_format((float) $details['fingerlings_loaded']) : '' }}</td>
                    <td>{{ isset($details['deaths']) ? number_format((float) $details['deaths']) : '' }}</td>
                    <td>{{ $details['hectares'] ?? '' }}</td>
                    @if ($canWrite)
                        <td>{{ $details['gender'] ?? '' }}</td>
                        <td>{{ $details['ips'] ?? '' }}</td>
                        <td>{{ $details['four_ps'] ?? '' }}</td>
                        <td>{{ $details['pwd'] ?? '' }}</td>
                        <td>{{ $details['osy'] ?? '' }}</td>
                        <td>{{ $details['elderly'] ?? '' }}</td>
                        <td>{{ $details['signature'] ?? '' }}</td>
                    @endif
                    @if ($canManageRecords)
                        <td>
                            @if ($canManageEntry)
                                <div class="record-actions">
                                    <button type="button" class="quiet" data-open="record-{{ $entry->id }}">Edit</button>
                                    <form method="post" action="{{ route('records.destroy', ['sector' => 'fisheries', 'record' => $entry->id]) }}" data-record data-delete-record data-delete-record-id="{{ $entry->id }}" onsubmit="return confirm('Remove this record? This cannot be undone.')">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="record_id" value="{{ $entry->id }}">
                                        <input type="hidden" name="name" value="{{ $details['name'] ?? 'record' }}">
                                        <button type="submit" class="quiet">Remove</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ 10 + (int) $canWrite * 7 + (int) $canManageRecords }}">No Fisheries records found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
