<div class="report-charts">
    @foreach ($charts as $key => $chart)
        @php
            $monthly = $chart['monthly'] ?? in_array($key, ['rice', 'corn', 'livestock', 'fisheries', 'vaccine'], true);
            $maximum = (float) max([0, ...array_values($chart['values'])]);
        @endphp
        <section class="panel report-chart" aria-labelledby="chart-{{ $key }}">
            <h2 id="chart-{{ $key }}">{{ $chart['title'] }}</h2>
            @if (isset($chart['description']))<p>{{ $chart['description'] }}</p>@endif
            @if (($summary[$key]['Records'] ?? count($chart['values'])) === 0)
                <p>{{ match ($key) {
                    'deaths-by-cause' => 'No deaths recorded for this period.',
                    'fingerling-transport' => 'No loading and unloading counts recorded for this period.',
                    default => 'No records for this period.',
                } }}</p>
            @else
                @if ($key === 'deaths-by-cause')
                    <p>Total deaths <strong>{{ number_format(array_sum($chart['values'])) }}</strong></p>
                @elseif ($key === 'fingerling-transport')
                    <p>{{ number_format($chart['unloaded']) }} of {{ number_format($chart['loaded']) }} loaded fingerlings were unloaded.</p>
                @elseif ($key === 'farmers' && $summary[$key]['Farmer types'] > count($chart['values']))
                    <p>Top {{ count($chart['values']) }} types by profile count.</p>
                @elseif ($key === 'fertilizer')
                    <p>Collection status of allocations recorded during this period.</p>
                    @php
                        $allocated = array_sum($chart['values']);
                        $collectedShare = $allocated > 0 ? round($chart['values']['Collected'] / $allocated * 100, 1) : null;
                    @endphp
                    @if ($collectedShare !== null)
                        <div class="chart-donut" style="--collected-share: {{ $collectedShare }}%" aria-hidden="true">
                            <span>{{ $collectedShare }}%<small>collected</small></span>
                        </div>
                        <span class="sr-only">{{ $collectedShare }} percent collected</span>
                    @endif
                @endif
                @if ($key === 'rice')
                    @php
                        $plotWidth = 720;
                        $plotHeight = 230;
                        $plotTop = 24;
                        $plotBottom = 170;
                        $riceMaximum = (float) max([0, ...array_values($chart['values'])]);
                        $ricePoints = collect($chart['values'])->values()->map(function ($value, $index) use ($chart, $plotWidth, $plotTop, $plotBottom, $riceMaximum) {
                            $count = count($chart['values']);
                            $x = $count > 1 ? 34 + ($index * ($plotWidth - 68) / ($count - 1)) : $plotWidth / 2;
                            $y = $plotBottom - (($value ?? 0) / max($riceMaximum, 1)) * ($plotBottom - $plotTop);

                            return ['x' => $x, 'y' => $y, 'label' => array_keys($chart['values'])[$index], 'value' => $value];
                        });
                        $riceLine = $ricePoints->map(fn (array $point) => $point['x'].','.$point['y'])->implode(' ');
                    @endphp
                    <div class="chart-scroll rice-line-scroll" tabindex="0" role="region" aria-label="{{ $chart['title'] }} line graph">
                        <svg class="rice-line-chart" viewBox="0 0 {{ $plotWidth }} {{ $plotHeight }}" role="img" aria-labelledby="rice-line-title rice-line-description">
                            <title id="rice-line-title">Rice harvest by month</title>
                            <desc id="rice-line-description">Monthly rice harvest quantities in kilograms for {{ $reportTitle }}.</desc>
                            <line x1="28" y1="{{ $plotBottom }}" x2="{{ $plotWidth - 16 }}" y2="{{ $plotBottom }}" class="rice-line-axis" />
                            <polyline points="{{ $riceLine }}" class="rice-line-path" />
                            @foreach ($ricePoints as $point)
                                <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" class="rice-line-point" />
                                <text x="{{ $point['x'] }}" y="{{ $plotBottom + 24 }}" text-anchor="middle" class="rice-line-month">{{ $point['label'] }}</text>
                                <text x="{{ $point['x'] }}" y="{{ max($plotTop - 6, $point['y'] - 10) }}" text-anchor="middle" class="rice-line-value">{{ $point['value'] === null ? '—' : rtrim(rtrim(number_format($point['value'], 2), '0'), '.') }}</text>
                            @endforeach
                        </svg>
                    </div>
                    <small>Harvest (kg)</small>
                @else
                <div @class(['chart-scroll' => $monthly]) @if ($monthly) tabindex="0" role="region" aria-label="{{ $chart['title'] }} chart" @endif>
                    <ol @class(['chart-bars', 'chart-bars-monthly' => $monthly])>
                        @foreach ($chart['values'] as $label => $value)
                            @php
                                $scale = $maximum > 0 ? round(($value ?? 0) / $maximum * 100, 3) : 0;
                            @endphp
                            <li @class(['chart-bar', 'chart-bar-alert' => $key === 'livestock' || $label === 'Pending']) style="--bar-size: {{ $scale }}%">
                                <span class="chart-bar-label">{{ $label }}</span>
                                <span class="chart-bar-track" aria-hidden="true"><span></span></span>
                                <strong class="chart-bar-value">{{ $value === null ? '—' : rtrim(rtrim(number_format($value, 4), '0'), '.') }}<span class="{{ $monthly ? 'sr-only' : '' }}">{{ $value === null ? ' No data' : ($chart['unit'] === '%' ? '%' : ' '.$chart['unit']) }}</span></strong>
                            </li>
                        @endforeach
                    </ol>
                </div>
                @if ($monthly)<small>{{ $chart['unit'] }} @if ($key === 'livestock') · A dash means no animals were loaded that month. @endif</small>@endif
                @endif
            @endif
        </section>
        @if ($key === 'rice')
            @include('agriculture-rice-comparison')
        @endif
    @endforeach
</div>
