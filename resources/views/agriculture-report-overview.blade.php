@php
    $recordCounts = array_column($summary, 'Records');
    $largestCount = max(1, ...$recordCounts);
@endphp

<section class="statistics-overview" aria-labelledby="statistics-overview-title">
    <div>
        <h2 id="statistics-overview-title">Records by sector</h2>
        <ol class="statistics-breakdown">
            @foreach ($summary as $key => $metrics)
                <li>
                    <a href="#report-sector-{{ $key }}">
                        <span>{{ $modules[$key][0] }}</span>
                        <span class="statistics-track" aria-hidden="true">
                            <span style="--record-share: {{ $metrics['Records'] / $largestCount * 100 }}%"></span>
                        </span>
                        <strong>{{ number_format($metrics['Records']) }}</strong>
                    </a>
                </li>
            @endforeach
        </ol>
    </div>
    <dl class="statistics-totals">
        <div>
            <dt>Total records</dt>
            <dd>{{ number_format(array_sum($recordCounts)) }}</dd>
        </div>
        <div>
            <dt>Sectors with records</dt>
            <dd>{{ count(array_filter($recordCounts)) }} <span>/ {{ count($recordCounts) }}</span></dd>
        </div>
    </dl>
</section>
