<section class="panel data" id="farmer-service-history">
    <div class="section-head">
        <h2>Farmer Service History</h2>
        <a class="button secondary" href="https://finder-rsbsa.da.gov.ph/" target="_blank" rel="noopener noreferrer" aria-label="RSBSA Finder (opens in a new tab)">RSBSA Finder</a>
        <form class="filters" method="get" action="{{ route('farmers.directory') }}">
            <label class="sr-only" for="farmer-search">Farmer name</label>
            <input id="farmer-search" name="q" value="{{ $search }}" maxlength="160" placeholder="Search farmer name">
            <button class="secondary">Search</button>
        </form>
    </div>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Farmer service history">
        <table class="farmer-masterlist">
            <thead><tr><th scope="col">Farmer</th><th scope="col">Barangay</th><th scope="col">Latest service</th><th scope="col">History</th></tr></thead>
            <tbody>
                @forelse ($farmerList as $farmer)
                    <tr>
                        <th scope="row"><button type="button" class="quiet" data-open="farmer-{{ $loop->index }}">{{ $farmer['name'] }}</button></th>
                        <td>{{ $farmer['barangays'] ?: '—' }}</td>
                        <td>{{ $farmer['history']->first()['date'] }}</td>
                        <td>{{ $farmer['history']->count() }} {{ Illuminate\Support\Str::plural('entry', $farmer['history']->count()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">No matching farmers found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('agriculture-pagination', ['paginator' => $farmerList->fragment('farmer-service-history')])
</section>

@foreach ($farmerList as $farmer)
    @php($historyPages = $farmer['history']->chunk($farmerList->perPage()))
    <dialog id="farmer-{{ $loop->index }}" aria-labelledby="farmer-title-{{ $loop->index }}" data-history-pages>
        <h2 id="farmer-title-{{ $loop->index }}">
            @if ($farmer['profileUrl'] !== null)
                <a href="{{ $farmer['profileUrl'] }}">{{ $farmer['name'] }}</a>
            @else
                {{ $farmer['name'] }}
            @endif
        </h2>
        <p><strong>Registration status</strong> <span @class(['badge', 'approved' => $farmer['registered']])>{{ $farmer['registered'] ? 'Farmer' : 'Not registered' }}</span></p>
        <p>Service history</p>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Farmer service history">
            <table>
                <thead><tr><th scope="col">Date</th><th scope="col">Sector</th><th scope="col">Barangay</th><th scope="col">Service</th></tr></thead>
                @foreach ($historyPages as $services)
                    <tbody data-history-page>
                    @foreach ($services as $service)
                        <tr>
                            <td>{{ $service['date'] }}</td><td>{{ $modules[$service['sector']][0] }}</td>
                            <td>{{ $service['barangay'] ?? '—' }}</td>
                            <td><a href="{{ $service['url'] }}">{{ $service['service'] }}</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        @if ($historyPages->count() > 1)
            <div class="records-pagination" data-history-controls hidden>
                <p data-history-count aria-live="polite"></p>
                <div class="pagination">
                    <button type="button" class="secondary" data-history-previous>Previous</button>
                    <button type="button" class="secondary" data-history-next>Next</button>
                </div>
            </div>
        @endif
        @if ($farmer['restricted'] !== [])
            <h3>History requiring access</h3>
            <ul class="stack">
                @foreach ($farmer['restricted'] as $sector => $pending)
                    <li>
                        {{ $modules[$sector][0] }}
                        @if ($pending)
                            <span class="badge pending">Request pending</span>
                        @else
                            <form method="post" action="{{ route('access.request') }}">
                                @csrf
                                <input type="hidden" name="sector" value="{{ $sector }}">
                                <input type="hidden" name="reason" value="Review cross-sector service history in the Farmers Masterlist">
                                <button type="submit" class="secondary" aria-label="Request access to {{ $modules[$sector][0] }}">Request access</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="dialog-actions"><button type="button" class="secondary" data-close>Close</button></div>
    </dialog>
@endforeach
