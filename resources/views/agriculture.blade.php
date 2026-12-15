@php
    $modules = config('agriculture');
    $user = auth()->user();
    $isHead = $user->sector === 'head';
    $report = request()->routeIs('reports');
    $access = request()->routeIs('access');
    $archive = request()->routeIs('archive');
    $directory = request()->routeIs('farmers.directory');
    $registeredFarmers = ($sector ?? null) === 'farmers';
    $useSectorBanner = isset($sector) && !$registeredFarmers;
    $tilapiaRegister = $tilapiaRegister ?? false;
    $showTilapiaSection = $showTilapiaSection ?? false;
    $livestockRegister = $livestockRegister ?? null;
    $livestockRegisters = $modules['livestock'][4];
    $crop = $crop ?? null;
    $monthlyAccomplished = $monthlyAccomplished ?? false;
    $cropOverview = $cropOverview ?? false;
    $cropSummaries = $cropSummaries ?? [];
    $cropLabels = $modules['high-value-crops'][4];
    $sectorBannerIcon = isset($sector) ? match ($sector) {
        'high-value-crops' => match ($crop ?? null) {
            'vegetable' => '🥬',
            'cacao' => '🫘',
            'banana' => '🍌',
            default => '🌱',
        },
        default => $modules[$sector][1],
    } : null;
    $title = $livestockRegisters[$livestockRegister][0] ?? match (true) {
        $tilapiaRegister => 'Tilapia Dispersal',
        $registeredFarmers => 'Registered Farmers',
        isset($sector) => $modules[$sector][0],
        $report => 'Statistical Reports',
        $access => 'Access Requests',
        $archive => 'Employee Archive',
        $directory => 'History',
        default => 'Office Overview',
    };
    $period = isset($year) ? ['year' => $year, 'quarter' => $quarter] : [];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · MAPS | LGU Sulop</title>
    <link rel="icon" type="image/png" href="{{ asset('map-logo.png') }}">
    <link rel="stylesheet" href="{{ asset('agriculture.css') }}">
    <script src="{{ asset('agriculture.js') }}" defer></script>
    <script src="{{ asset('auth-ui.js') }}" defer></script>
</head>
<body data-user="{{ $user->id }}" data-sync="{{ route('sync.session') }}" data-offline-url="{{ route('offline.workspace') }}" data-worker-url="{{ asset('map-offline-worker.js') }}">
<div class="shell">
    <aside class="sidebar" id="workspace-sidebar">
        <a class="brand" href="{{ route('dashboard') }}"><span class="map-logo" aria-hidden="true"></span><span>MAPS<small>Management of Agricultural Production and Services</small></span></a>
        <nav aria-label="Main navigation">
            <span class="group-label">WORKSPACE</span>
            @if ($isHead)<a @class(['active' => request()->routeIs('dashboard')]) href="{{ route('dashboard') }}"><span aria-hidden="true">▦</span> Office Overview</a>@endif
            <a @class(['active' => $report]) href="{{ route('reports') }}"><span aria-hidden="true">▤</span> Statistical Reports</a>
            <a @class(['active' => $access]) href="{{ route('access') }}"><span aria-hidden="true">◈</span> Access Requests</a>
            @if ($isHead)<a @class(['active' => $archive]) href="{{ route('archive') }}"><span aria-hidden="true">🗃️</span> Employee Archive</a>@endif
            <a @class(['active' => $directory]) href="{{ route('farmers.directory') }}"><span aria-hidden="true">🕘</span> History</a>
            @if (isset($visible['farmers']))
                <a @class(['active' => $registeredFarmers]) href="{{ route('sector', ['sector' => 'farmers', 'profiles' => 1]) }}"><span aria-hidden="true">{{ $modules['farmers'][1] }}</span> Registered Farmers</a>
            @endif
            @if (count($visible)) <span class="group-label">SECTORS</span> @endif
            @foreach ($visible as $key => [$label, $icon])
                @continue($key === 'farmers')
                @continue($key === 'vaccine' && isset($visible['livestock']))
                @continue($key === 'fertilizer' && (isset($visible['rice']) || isset($visible['corn'])))
                @if ($key === 'vaccine' && !isset($visible['livestock']))
                    <span class="group-label">Vaccination</span>
                @endif
                <a @class([
                    'subnav' => $key === 'vaccine',
                    'subnav-nested' => $key === 'vaccine',
                    'active' => ($sector ?? null) === $key && ! in_array($key, ['corn', 'fisheries'], true) && !$tilapiaRegister && $livestockRegister === null && $crop === null && !$monthlyAccomplished,
                ]) href="{{ route('sector', $key) }}"><span aria-hidden="true">{{ $icon }}</span>{{ $key === 'vaccine' ? 'Pet Vaccination' : $label }}</a>
                @if ($key === 'fisheries')
                    <a @class(['subnav', 'active' => ($sector ?? null) === 'fisheries']) href="{{ route('sector', 'fisheries') }}#tilapia-dispersal">Tilapia Dispersal</a>
                @elseif ($key === 'corn')
                    <a @class(['subnav', 'active' => ($sector ?? null) === 'corn']) href="{{ route('sector', $key) }}#monthly-planting-accomplishment">Monthly Planting Accomplishment</a>
                @elseif ($key === 'livestock')
                    @foreach ($livestockRegisters as $registerKey => [$registerLabel])
                        <a @class(['subnav', 'active' => $livestockRegister === $registerKey]) href="{{ route('sector', ['sector' => $key, 'register' => $registerKey]) }}">{{ $registerKey === 'vaccination' ? 'Livestock Vaccination' : $registerLabel }}</a>
                        @if ($registerKey === 'vaccination' && isset($visible['vaccine']))
                            <a @class(['subnav', 'subnav-nested', 'active' => ($sector ?? null) === 'vaccine']) href="{{ route('sector', 'vaccine') }}">Pet Vaccination</a>
                        @endif
                    @endforeach
                @elseif ($key === 'high-value-crops')
                    @foreach ($cropLabels as $cropKey => $cropLabel)
                        <a @class(['subnav', 'active' => $crop === $cropKey && !$monthlyAccomplished]) href="{{ route('sector', ['sector' => $key, 'crop' => $cropKey]) }}">{{ $cropLabel }} Production Report</a>
                    @endforeach
                    <a @class(['subnav', 'active' => $monthlyAccomplished]) href="{{ route('sector', ['sector' => $key, 'report' => 'monthly-accomplished']) }}">Monthly Accomplished Report</a>
                @endif
                @if (in_array($key, ['rice', 'corn'], true) && isset($visible['fertilizer']))
                    <a @class(['subnav', 'active' => ($sector ?? null) === 'fertilizer' && request()->query('from') === $key]) href="{{ route('sector', ['sector' => 'fertilizer', 'from' => $key]) }}">Fertilizer / Abuno</a>
                @endif
            @endforeach
        </nav>
        <details class="account-menu">
            <summary class="account">
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span>
                    <strong>{{ $user->name }}</strong>
                    <small>{{ $isHead ? 'Agriculture Head' : ($modules[$user->sector][0] ?? 'Employee') }}</small>
                </span>
            </summary>
            <button class="secondary account-menu-option" type="button" data-open="offline-passcode-settings" aria-haspopup="dialog">
                <span class="passcode-icon" aria-hidden="true"></span>
                <span data-offline-passcode-reset-label="Reset offline passcode">Set offline passcode</span>
            </button>
            @unless ($isHead)
                <button class="secondary account-menu-option" type="button" data-open="resign-dialog" aria-haspopup="dialog">Resign</button>
            @endunless
        </details>
        <form class="logout" method="post" action="{{ route('logout') }}" data-auth-form>@csrf <button class="quiet">Sign out</button></form>
    </aside>
    <main>
        <header class="topbar">
            <div class="topbar-title">
                <button type="button" class="secondary sidebar-toggle" aria-label="Toggle sidebar" aria-controls="workspace-sidebar" aria-expanded="true" hidden>
                    <span aria-hidden="true">☰</span>
                </button>
                <span>Agriculture Office <span class="muted">/</span> {{ $title }}</span>
            </div>
            <button type="button" class="sync-control" data-open="sync-dialog"><span class="dot"></span><span data-sync-label>Online</span></button>
        </header>
        <div @class(['content', 'statistics' => $report])>
            @if (session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
            @if ($errors->any())<div class="notice error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @if ($report)
                <header class="statistics-heading">
                    <h1>{{ $title }}</h1>
                    <p>{{ $reportTitle }}</p>
                </header>
            @else
            <section @class([
                'banner',
                'banner-overview' => $registeredFarmers || (request()->routeIs('dashboard') && $isHead),
                'banner-sector' => $useSectorBanner,
                'banner-sector-'.($sector ?? '') => $useSectorBanner,
                'banner-crop-'.($crop ?? '') => ($sector ?? null) === 'high-value-crops' && $crop !== null,
                'banner-register-'.($livestockRegister ?? '') => ($sector ?? null) === 'livestock' && $livestockRegister !== null,
            ])>
                <div class="banner-copy"><p class="kicker"><span class="map-logo" aria-hidden="true"></span>{{ $useSectorBanner ? 'SECTOR WORKSPACE' : 'LGU SULOP · MUNICIPAL AGRICULTURE OFFICE' }}</p>
                <h1>{{ $title }}</h1>
                <p>{{ isset($sector) ? $modules[$sector][2] : match (true) {
                    $access => 'Manage access to agricultural sector records.',
                    $archive => 'Review resigned employees and their saved records.',
                    $directory => 'Find farmers and view service history from the sectors you can access.',
                    default => 'Monitor your office’s agricultural activities in one workspace.',
                } }}</p></div>
                @if ($useSectorBanner)<span class="sector-banner-art" aria-hidden="true">{{ $sectorBannerIcon }}</span>@endif
                @if ($canCreate ?? false)<button type="button" class="light" data-open="new-record">+ New record</button>
                @elseif (!$report && !$access && !$archive && !$directory && !isset($sector))<a class="button light" href="{{ route('reports', $period) }}">View reports</a>@endif
            </section>
            @endif

            @unless ($access || $archive || $directory || $tilapiaRegister || $livestockRegister !== null || $crop !== null || $monthlyAccomplished)
                <form @class(['filters', 'statistics-filters' => $report]) method="get">
                    @if (($sector ?? null) === 'fertilizer' && in_array(request()->query('from'), ['rice', 'corn'], true))
                        <input type="hidden" name="from" value="{{ request()->query('from') }}">
                    @endif
                    @if (isset($sector))
                        @if ($sector === 'farmers')<input type="hidden" name="profiles" value="1">@endif
                        @if ($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
                        @if ($sector === 'fertilizer' && in_array(request('status'), ['Collected', 'Pending'], true))
                            <input type="hidden" name="status" value="{{ request('status') }}">
                        @endif
                    @endif
                    <label>Year <input type="number" name="year" min="1900" max="2200" value="{{ $year }}" required></label>
                    <label>Reporting period <select name="quarter"><option value="0">Annual</option>@foreach (range(1, 4) as $q)<option value="{{ $q }}" @selected($quarter === $q)>Quarter {{ $q }}</option>@endforeach</select></label>
                    @if ($report)
                        <label>Sector <select name="sector"><option value="">All accessible sectors</option>@foreach ($visible as $key => [$label])<option value="{{ $key }}" @selected($selected === $key)>{{ $label }}</option>@endforeach</select></label>
                    @endif
                    <button class="secondary">{{ $report ? 'Apply filters' : 'Apply' }}</button>
                    @if ($report && ($selected !== null || $quarter !== 0 || $year !== now('Asia/Manila')->year))
                        <a href="{{ route('reports') }}">Reset filters</a>
                    @endif
                    @if ($report && count($summary))
                        @php
                            $export = $period + ['sector' => $selected];
                        @endphp
                        <a class="button secondary statistics-export" href="{{ route('reports', $export + ['format' => 'pdf']) }}">Download PDF</a>
                    @endif
                </form>
                @if ($report)
                    @if ($summary !== [])
                        @include('agriculture-report-overview')
                        <nav class="statistics-navigation" aria-label="Report sections">
                            @if ($charts !== [])<a href="#report-charts">Sector charts</a>@endif
                            <a href="#report-totals">Sector totals</a>
                        </nav>
                    @endif
                    @if ($charts !== [])
                    <div class="report-sectors">
                        <h2 class="statistics-section-title" id="report-charts" tabindex="-1">Sector charts</h2>
                        @foreach (collect($charts)->groupBy(fn (array $chart, string $key) => $chart['sector'] ?? $key, preserveKeys: true) as $chartSector => $sectorCharts)
                            <section class="report-sector" aria-labelledby="report-sector-{{ $chartSector }}">
                                <h3 id="report-sector-{{ $chartSector }}">{{ $modules[$chartSector][0] }}</h3>
                                @include('agriculture-report-charts', ['charts' => $sectorCharts])
                            </section>
                        @endforeach
                    </div>
                    @endif
                @endif
                @if (!isset($sector))
                    @if ($report && $summary !== [])
                        <h2 class="statistics-section-title" id="report-totals" tabindex="-1">Sector totals</h2>
                    @endif
                    <div class="cards">
                    @forelse ($summary as $key => $metrics)
                        <article class="panel sector-card">
                            <div @class(['sector-card-banner', 'sector-card-banner-'.$key]) aria-hidden="true">
                                @if ($key === 'high-value-crops')
                                    <span>🥬</span><span>🫘</span><span>🍌</span>
                                @else
                                    <span>{{ $modules[$key][1] }}</span>
                                @endif
                            </div>
                            <h2><a href="{{ route('sector', ['sector' => $key] + $period) }}">{{ $modules[$key][0] }}</a></h2>
                            <dl>@foreach ($metrics as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                        </article>
                    @empty <div class="panel">No sectors are available for your account. Use Access Requests to ask for access.</div>
                    @endforelse
                    </div>
                @endif

            @endunless

            @if (isset($sector))
                <div class="metric-grid">
                @foreach ($summary[$sector] as $label => $value)
                    @continue($registeredFarmers && $label === 'Farmer types')
                    <article class="panel metric"><span>{{ $label }}</span><strong>{{ is_numeric($value) ? number_format($value, fmod((float) $value, 1) === 0.0 ? 0 : 2) : $value }}</strong></article>
                @endforeach
                </div>
            @endif
            @if ($cropOverview)
                <section class="crop-overview" aria-labelledby="crop-overview-title">
                    <div class="section-head">
                        <div><h2 id="crop-overview-title">Production by crop</h2><p>Combined High Value Crops summary for {{ $year }}{{ $quarter ? ' · Quarter '.$quarter : '' }}</p></div>
                    </div>
                    <div class="cards">
                        @foreach ($cropSummaries as $cropKey => $cropSummary)
                            <article class="panel sector-card">
                                <div class="sector-card-banner sector-card-banner-crop-{{ $cropKey }}" aria-hidden="true"></div>
                                <h2><a href="{{ route('sector', ['sector' => 'high-value-crops', 'crop' => $cropKey] + $period) }}">{{ $cropSummary['label'] }}</a></h2>
                                <dl>
                                    <div><dt>Records</dt><dd>{{ number_format($cropSummary['records']) }}</dd></div>
                                    <div><dt>Production (kg)</dt><dd>{{ number_format($cropSummary['production'], 3) }}</dd></div>
                                </dl>
                                <a class="button secondary" href="{{ route('sector', ['sector' => 'high-value-crops', 'crop' => $cropKey] + $period) }}">View {{ $cropSummary['label'] }}</a>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
            @if (!$report && !isset($sector) && isset($summary['rice']) && !$access && !$archive && !$directory)
                @include('agriculture-rice-comparison')
            @endif

            @if ($directory)
                @include('agriculture-farmer-directory')
            @endif

            @if (isset($sector) && !$cropOverview)
                @php
                    $recordsAnchor = $sector === 'corn' ? 'monthly-planting-accomplishment' : ($showTilapiaSection ? 'tilapia-dispersal' : 'sector-records');
                @endphp
                <section class="panel data" id="{{ $recordsAnchor }}" @if ($sector === 'corn') aria-labelledby="monthly-planting-title" @endif>
                    <div class="section-head">
                    @if ($sector === 'corn')
                        <div><h2 id="monthly-planting-title">Monthly Planting Accomplishment</h2><p>Sulop, Davao del Sur · {{ $plantingMonth->format('F Y') }} · Area planted in hectares</p></div>
                    @elseif ($livestockRegister !== null)
                        <div><h2>{{ $livestockRegister === 'vaccination' ? 'Vaccination Report' : $title }}</h2><p>Municipal Agriculture Office · Sulop, Davao del Sur · {{ $livestockRegister === 'vaccination' ? $plantingMonth->format('F Y') : 'CY '.$year }}</p></div>
                    @elseif ($tilapiaRegister)
                        <div><h2>Tilapia Fingerlings Dispersal and Sales</h2><p>Provincial Tilapia Nursery and Hatchery · Bansalan, Davao del Sur</p></div>
                    @elseif ($monthlyAccomplished)
                        <div><h2>Monthly Accomplished Report</h2><p>Municipality of Sulop, Davao del Sur · {{ $plantingMonth->format('F Y') }} · {{ $barangay ?: 'All barangays' }}</p></div>
                    @elseif ($crop !== null)
                        <div><h2>{{ $cropLabels[$crop] }} Production Report</h2><p>{{ $plantingMonth->format('F Y') }} · {{ $barangay ?: 'All barangays' }}</p></div>
                    @else
                        <h2>{{ $registeredFarmers ? 'Farmer Profiles' : $modules[$sector][0].' Records' }}</h2>
                    @endif
                    @if ($sector === 'corn')
                        <a class="button secondary" href="{{ route('sector', ['sector' => 'corn', 'month' => $plantingMonth->format('Y-m'), 'q' => $search, 'format' => 'pdf']) }}">Download PDF</a>
                    @elseif ($tilapiaRegister)
                        <a class="button secondary" href="{{ route('sector', ['sector' => 'fisheries', 'register' => 'tilapia', 'month' => $plantingMonth?->format('Y-m'), 'q' => $search, 'format' => 'pdf'] + $period) }}">Download PDF</a>
                    @elseif ($showTilapiaSection)
                        <a class="button secondary" href="{{ route('sector', ['sector' => 'fisheries', 'register' => 'tilapia', 'month' => $plantingMonth?->format('Y-m'), 'q' => $search, 'format' => 'pdf'] + $period) }}">Download PDF</a>
                    @elseif ($livestockRegister !== null)
                        <a class="button secondary" href="{{ route('sector', ['sector' => 'livestock', 'register' => $livestockRegister, 'month' => $plantingMonth?->format('Y-m'), 'q' => $search, 'format' => 'pdf'] + $period + request()->only('record_id')) }}">Download PDF</a>
                    @elseif ($crop !== null || $monthlyAccomplished)
                        <a class="button secondary" href="{{ route('sector', ['sector' => 'high-value-crops', 'crop' => $crop, 'report' => $monthlyAccomplished ? 'monthly-accomplished' : null, 'month' => $plantingMonth->format('Y-m'), 'barangay' => $barangay, 'q' => $search, 'format' => 'pdf'] + request()->only('record_id')) }}">Download PDF</a>
                    @endif
                    <form class="filters" method="get">
                        @if ($tilapiaRegister)<input type="hidden" name="register" value="tilapia">@endif
                        @if ($sector === 'farmers')<input type="hidden" name="profiles" value="1">@endif
                        @if ($livestockRegister !== null)
                            <input type="hidden" name="register" value="{{ $livestockRegister }}">
                            @if ($livestockRegister === 'vaccination')
                                <label>Month <input type="month" name="month" value="{{ $plantingMonth->format('Y-m') }}" required></label>
                            @else
                                <label>Calendar year <input type="number" name="year" min="1900" max="2200" value="{{ $year }}" required></label>
                            @endif
                        @else
                            <input type="hidden" name="year" value="{{ $year }}">
                        @endif
                        @if ($crop !== null || $monthlyAccomplished)
                            @if ($monthlyAccomplished)<input type="hidden" name="report" value="monthly-accomplished">@endif
                            @if ($crop !== null)<input type="hidden" name="crop" value="{{ $crop }}">@endif
                            <label>Month <input type="month" name="month" value="{{ $plantingMonth->format('Y-m') }}" required></label>
                            <label>Barangay
                                @include('agriculture-barangay-select', [
                                    'field' => 'barangay', 'selected' => $barangay, 'required' => false, 'placeholder' => 'All barangays',
                                ])
                            </label>
                        @endif
                        <input type="hidden" name="quarter" value="{{ $quarter }}">
                        @if ($sector === 'corn')
                            <label>Planting month <input type="month" name="month" value="{{ $plantingMonth->format('Y-m') }}" required></label>
                        @elseif ($crop === null && !$monthlyAccomplished && $livestockRegister !== 'vaccination')
                            <label>Month <input type="month" name="month" value="{{ $plantingMonth?->format('Y-m') }}"></label>
                        @endif
                        <label class="sr-only" for="search">Search records</label><input id="search" name="q" value="{{ $search }}" placeholder="Search name or area">
                        @if ($sector === 'fertilizer')
                            @if (in_array(request()->query('from'), ['rice', 'corn'], true))
                                <input type="hidden" name="from" value="{{ request()->query('from') }}">
                            @endif
                            <label class="sr-only" for="status-filter">Collection status</label><select id="status-filter" name="status"><option value="">All statuses</option>@foreach (['Collected', 'Pending'] as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select>
                        @endif
                        <button class="secondary">Search</button>
                    </form></div>
                    @if ($sector === 'corn')
                        @include('agriculture-corn')
                    @elseif ($tilapiaRegister)
                        @include('agriculture-tilapia')
                    @else
                    @php
                        $recordColumns = $modules[$sector][3];
                        $farmerNameColumns = match ($sector) {
                            'rice' => ['farmer_name'],
                            'livestock' => ['farmer_name', 'first_name', 'last_name'],
                            default => ['name'],
                        };
                        $showRecordDate = !$monthlyAccomplished && $sector !== 'fertilizer';
                        if ($sector === 'fertilizer') {
                            $recordColumns = ['collected_at' => $recordColumns['collected_at']] + $recordColumns;
                        }
                        if ($livestockRegister !== null) {
                            $recordColumns = $livestockRegisters[$livestockRegister][1];
                            if (!$canWrite) {
                                unset($recordColumns['sex'], $recordColumns['birth_date'], $recordColumns['contact'], $recordColumns['signature']);
                                if ($livestockRegister === 'vaccination') {
                                    unset($recordColumns['address'], $recordColumns['purok'], $recordColumns['reason'], $recordColumns['remarks']);
                                }
                            }
                        }
                        if ($vaccinationColumns !== []) {
                            $recordColumns = array_merge(...array_column($vaccinationColumns, 1));
                            $showRecordDate = false;
                        }
                        if ($sector === 'farmers') {
                            $recordColumns['barangay'][0] = 'Barangay';
                            unset($recordColumns['contact'], $recordColumns['assets']);
                            $afterBirthDate = array_search('birth_date', array_keys($recordColumns), true) + 1;
                            $recordColumns = array_slice($recordColumns, 0, $afterBirthDate, true)
                                + ['age' => ['Age']] + array_slice($recordColumns, $afterBirthDate, null, true);
                        }
                        if ($sector === 'high-value-crops') {
                            unset($recordColumns['remarks']);
                            if ($crop !== 'vegetable') {
                                unset($recordColumns['vegetable_type']);
                            }
                            if ($crop !== null) {
                                unset($recordColumns['crop']);
                                $recordColumns['commodity'][0] = $modules['high-value-crops'][5][$crop];
                                if ($crop !== 'banana') {
                                    unset($recordColumns['expansion']);
                                }
                            }
                        }
                        if ($monthlyAccomplished) {
                            $recordColumns = [
                                'name' => ['Name'],
                                'hectares' => ['Area (ha)'],
                                'commodity' => ['Commodity'],
                                'quantity' => ['Total production (kg)'],
                                'remarks' => ['Remarks'],
                            ];
                        }
                    @endphp
                    @if ($showTilapiaSection)
                        @include('agriculture-fisheries', ['records' => $records, 'farmerProfileUrls' => $farmerProfileUrls])
                    @else
                    <div class="table-wrap" tabindex="0" role="region" aria-label="{{ $title }} records"><table>
                        <thead>
                        @if ($vaccinationColumns !== [])
                            <tr>
                                @foreach ($vaccinationColumns as [$groupLabel, $groupColumns])
                                    @if ($groupLabel === '')
                                        @foreach ($groupColumns as [$label])<th rowspan="2" scope="col">{{ $label }}</th>@endforeach
                                    @else
                                        <th colspan="{{ count($groupColumns) }}" scope="colgroup">{{ $groupLabel }}</th>
                                    @endif
                                @endforeach
                                @if ($canManageRecords)<th rowspan="2" scope="col">Action</th>@endif
                            </tr>
                            <tr>
                                @foreach ($vaccinationColumns as [$groupLabel, $groupColumns])
                                    @continue($groupLabel === '')
                                    @foreach ($groupColumns as [$label])<th scope="col">{{ $label }}</th>@endforeach
                                @endforeach
                            </tr>
                        @elseif ($poultryTotals !== null)
                            <tr>
                                <th rowspan="2" scope="col">No.</th>
                                <th rowspan="2" scope="col">Name of Poultry Farm</th>
                                <th colspan="2" scope="colgroup">Government</th>
                                <th colspan="2" scope="colgroup">Location</th>
                                <th rowspan="2" scope="col">Number of Heads</th>
                                <th rowspan="2" scope="col">Number of Eggs</th>
                                <th rowspan="2" scope="col">Remarks</th>
                                @if ($canManageRecords)<th rowspan="2" scope="col">Action</th>@endif
                            </tr>
                            <tr>
                                <th class="government-check" scope="col">Yes</th><th class="government-check" scope="col">No</th>
                                <th scope="col">Purok</th><th scope="col">Barangay</th>
                            </tr>
                        @elseif ($livestockRegister === 'routine-services')
                            <tr>
                                <th rowspan="3" scope="col">Date</th>
                                <th rowspan="3" scope="col">Barangay</th>
                                <th colspan="{{ $canWrite ? 4 : 2 }}" scope="colgroup">Client information</th>
                                <th>Animal information</th>
                                <th colspan="6" scope="colgroup">Activity (no. of heads)</th>
                                @if ($canWrite)<th rowspan="3" scope="col">Signature</th>@endif
                                @if ($canManageRecords)<th rowspan="3" scope="col">Action</th>@endif
                            </tr>
                            <tr>
                                <th rowspan="2" scope="col">First name</th>
                                <th rowspan="2" scope="col">Last name</th>
                                @if ($canWrite)
                                    <th rowspan="2" scope="col">Sex</th>
                                    <th rowspan="2" scope="col">Contact no.</th>
                                @endif
                                <th rowspan="2" scope="col">Species</th>
                                <th colspan="2" scope="colgroup">Deworming</th>
                                <th colspan="2" scope="colgroup">Vitamin supplement</th>
                                <th colspan="2" scope="colgroup">Treatment</th>
                            </tr>
                            <tr>
                                @foreach (['Deworming', 'Vitamin supplement', 'Treatment'] as $activity)
                                    <th scope="col" aria-label="{{ $activity }} (male heads)">M</th>
                                    <th scope="col" aria-label="{{ $activity }} (female heads)">F</th>
                                @endforeach
                            </tr>
                        @else
                        <tr>
                            @if ($showRecordDate)<th>{{ match (true) { $poultryTotals !== null => 'No.', $registeredFarmers => 'Date of Register', default => 'Date' } }}</th>@endif
                            @foreach ($recordColumns as $key => [$label])
                                @if ($poultryTotals !== null && $key === 'government')
                                    <td>{{ ($values[$key] ?? null) === 'Yes' ? '/' : '' }}</td>
                                    <td>{{ ($values[$key] ?? null) === 'No' ? '/' : '' }}</td>
                                    @continue
                                @endif
                                <th>{{ $label }}@if ($sector === 'high-value-crops' && $key === 'frequency')<br><small>(Monthly)</small>@endif</th>
                            @endforeach
                            @if ($canManageRecords)<th>Action</th>@endif
                        </tr>
                        @endif
                        </thead>
                        <tbody>
                        @forelse ($records as $entry)
                            @php
                                $values = json_decode($entry->details, true);
                                if ($registeredFarmers && !empty($values['birth_date'])) {
                                    $values['age'] = (int) \Illuminate\Support\Carbon::parse($values['birth_date'], 'Asia/Manila')
                                        ->diffInYears(now('Asia/Manila')->startOfDay());
                                }
                                $canManageEntry = $canManageRecords && (($isHead && $registeredFarmers) || (int) $entry->user_id === (int) auth()->id());
                            @endphp
                            <tr id="sector-record-{{ $entry->id }}" data-record-id="{{ $entry->id }}">@if ($showRecordDate)<td>{{ $poultryTotals !== null ? $records->firstItem() + $loop->index : $entry->record_date }}</td>@endif
                            @foreach ($recordColumns as $key => [$label])
                                @if ($poultryTotals !== null && $key === 'government')
                                    <td class="government-check">{{ ($values[$key] ?? null) === 'Yes' ? '✓' : '' }}</td>
                                    <td class="government-check">{{ ($values[$key] ?? null) === 'No' ? '✓' : '' }}</td>
                                    @continue
                                @endif
                                @if (isset($farmerProfileUrls[$entry->id], $values[$key]) && in_array($key, $farmerNameColumns, true))
                                    <td><a href="{{ $farmerProfileUrls[$entry->id] }}">{{ $values[$key] }}</a></td>
                                    @continue
                                @endif
                                <td>{{ match (true) {
                                    $key === 'record_date' => $entry->record_date,
                                    $poultryTotals !== null && in_array($key, ['heads', 'eggs'], true) && isset($values[$key]) => number_format($values[$key]),
                                    $sector === 'high-value-crops' && $key === 'crop' => $cropLabels[$values[$key]] ?? '—',
                                    $sector === 'vaccine' && $key === 'vaccine' && isset($values[$key]) && strcasecmp(trim($values[$key]), 'rabies') === 0 => 'Anti-Rabies',
                                    $sector === 'fertilizer' && $key === 'bags_collected' => $values[$key] ?? (($values['status'] ?? null) === 'Collected' ? ($values['quantity'] ?? 0) : 0),
                                    $sector === 'fertilizer' && $key === 'bags_remaining' => $values[$key] ?? (($values['quantity'] ?? 0) - (($values['status'] ?? null) === 'Collected' ? ($values['quantity'] ?? 0) : 0)),
                                    default => $values[$key] ?? '—',
                                } }}</td>
                            @endforeach
                            @if ($canManageRecords)
                                <td>@if ($canManageEntry)<div class="record-actions">
                                    <button type="button" class="quiet" data-open="record-{{ $entry->id }}">Edit</button>
                                    <form method="post" action="{{ route('records.destroy', [$sector, $entry->id]) }}" data-record data-delete-record data-delete-record-id="{{ $entry->id }}" onsubmit="return confirm('Remove this record? This cannot be undone.')">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="record_id" value="{{ $entry->id }}">
                                        <input type="hidden" name="name" value="{{ $values['name'] ?? $values['farmer_name'] ?? 'record' }}">
                                        <button type="submit" class="quiet">Remove</button>
                                    </form>
                                </div>@endif</td>
                            @endif</tr>
                        @empty <tr><td colspan="{{ count($recordColumns) + (int) $canManageRecords + (int) $showRecordDate + (int) ($poultryTotals !== null) }}" class="empty">No records found.</td></tr>
                        @endforelse
                        </tbody>
                        @if ($poultryTotals !== null)
                            <tfoot><tr><th scope="row" colspan="6">Total</th><td>{{ number_format($poultryTotals[0]) }}</td><td>{{ number_format($poultryTotals[1]) }}</td><td></td>@if ($canManageRecords)<td></td>@endif</tr></tfoot>
                        @endif
                    </table></div>
                    @endif
                    @endif
                    @include('agriculture-pagination', ['paginator' => $records->fragment($recordsAnchor)])
                </section>
                @if ($canCreate)
                    <dialog id="new-record">
                        <h2>{{ match (true) {
                            $registeredFarmers => 'New farmer profile',
                            $crop !== null && !$monthlyAccomplished => 'New '.$cropLabels[$crop].' production record',
                            $showTilapiaSection => 'New Tilapia dispersal record',
                            default => 'New '.strtolower($modules[$sector][0]).' record',
                        } }}</h2>
                        <form method="post" action="{{ route('records.store', $sector) }}" data-record class="stack">
                            @csrf <input type="hidden" name="submission_id" value="{{ Illuminate\Support\Str::uuid() }}">
                            @include(($tilapiaRegister || $showTilapiaSection) ? 'agriculture-tilapia-fields' : 'agriculture-fields', ['entry' => null])
                            <div class="dialog-actions"><button type="button" class="secondary" data-close>Cancel</button><button>Save record</button></div>
                        </form>
                    </dialog>
                @endif
                @if ($canManageRecords)
                    @foreach ($records as $entry)
                        @continue(!($isHead && $registeredFarmers) && (int) $entry->user_id !== (int) auth()->id())
                        <dialog id="record-{{ $entry->id }}">
                            <h2>{{ $crop !== null && !$monthlyAccomplished ? 'Edit '.$cropLabels[$crop].' production record' : 'Edit record' }}</h2>
                            <form method="post" action="{{ route('records.update', [$sector, $entry->id]) }}" data-record class="stack">
                                @csrf @method('PATCH') <input type="hidden" name="revision" value="{{ $entry->updated_at }}">
                                @php
                                    $editTilapia = $sector === 'fisheries' && strcasecmp(json_decode($entry->details, true)['species'] ?? '', 'Tilapia') === 0;
                                @endphp
                                @include($editTilapia ? 'agriculture-tilapia-fields' : 'agriculture-fields', ['entry' => $entry])
                                <div class="dialog-actions"><button type="button" class="secondary" data-close>Cancel</button><button>Save changes</button></div>
                            </form>
                        </dialog>
                    @endforeach
                @endif
            @endif

            @if (isset($recent))
                <section class="panel data" id="recent-activity"><div class="section-head"><h2>Recent Activity</h2></div>
                    <div class="table-wrap" tabindex="0" role="region" aria-label="Recent activity"><table><thead><tr><th>Record</th><th>Sector</th><th>Date</th></tr></thead><tbody>
                        @forelse ($recent as $entry)<tr><td>{{ json_decode($entry->details, true)['name'] }}</td><td><a href="{{ route('sector', $entry->sector) }}">{{ $modules[$entry->sector][0] }}</a></td><td>{{ $entry->record_date }}</td></tr>
                        @empty <tr><td colspan="3" class="empty">Activity will appear after the first record is saved.</td></tr>@endforelse
                    </tbody></table></div>
                    @include('agriculture-pagination', ['paginator' => $recent->fragment('recent-activity')])
                </section>
            @endif

            @if ($archive)
                @include('agriculture-employee-archive')
            @endif
            @if ($access)
                @if (!$head && count($available = array_diff_key($modules, $visible)))
                    <section class="panel"><h2>Request sector access</h2>
                        <form method="post" action="{{ route('access.request') }}" class="stack">
                            @csrf <label>Sector <select name="sector">@foreach ($available as $key => [$label])<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                            <label>Reason <textarea name="reason" maxlength="500" required></textarea></label><div><button>Submit request</button></div>
                        </form>
                    </section>
                @endif
                <section class="panel data" id="access-requests"><div class="section-head"><h2>{{ $head ? 'Sector access requests' : 'My requests' }}</h2></div>
                    <div class="table-wrap" tabindex="0" role="region" aria-label="Access requests"><table><thead><tr><th>Employee</th><th>Sector</th><th>Reason</th><th>Status</th>@if ($head)<th>Action</th>@endif</tr></thead><tbody>
                        @forelse ($requests as $item)
                            <tr><td>{{ $item->name }}@if ($head)<br><small>{{ $item->email }}</small>@endif</td><td>{{ $modules[$item->sector][0] }}</td><td>{{ $item->reason }}</td><td><span class="badge {{ $item->status }}">{{ ucfirst($item->status) }}</span></td>
                            @if ($head)<td>
                                @if ($item->status !== 'denied' && $item->assigned_sector !== $item->sector)
                                    <form class="actions" method="post" action="{{ route('access.decide', $item->id) }}">
                                        @csrf @method('PATCH')
                                        @if ($item->status === 'pending')<button name="status" value="approved">Approve</button>@endif
                                        <button class="secondary" name="status" value="denied">{{ $item->status === 'approved' ? 'Revoke' : 'Deny' }}</button>
                                    </form>
                                @endif
                            </td>@endif</tr>
                        @empty <tr><td colspan="5" class="empty">No access requests yet.</td></tr>@endforelse
                    </tbody></table></div>
                    @include('agriculture-pagination', ['paginator' => $requests->fragment('access-requests')])
                </section>
            @endif
        </div>
    </main>
</div>
<dialog id="sync-dialog">
    <h2>Record sync</h2>
    <p>Record drafts sync when the connection returns and you’re signed in to the same account.</p>
    <p><a href="{{ route('offline.workspace') }}">Open offline workspace</a> <span data-offline-status></span></p>
    <div data-sync-items></div>
    <div class="dialog-actions"><button type="button" class="secondary" data-close>Close</button><button type="button" data-retry>Sync now</button></div>
</dialog>
@unless ($isHead)
    <dialog id="resign-dialog" aria-labelledby="resign-heading">
        <form method="post" action="{{ route('account.resign') }}">
            @csrf
            <h2 id="resign-heading">Resign from your sector?</h2>
            <p>You will be signed out and lose workspace access. The Agriculture Head can still view your saved records in the archive.</p>
            <div class="dialog-actions">
                <button type="button" class="secondary" data-close>Cancel</button>
                <button type="submit">Confirm resignation</button>
            </div>
        </form>
    </dialog>
@endunless
<dialog id="offline-passcode-settings" class="offline-passcode-dialog" aria-labelledby="offline-setup-heading">
    @include('agriculture-offline-passcode', ['showClose' => true])
</dialog>
<div class="toast" role="status" hidden></div>
@include('agriculture-auth-loading', ['message' => 'Signing out…'])
</body>
</html>
