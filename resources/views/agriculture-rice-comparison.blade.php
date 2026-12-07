@php($currentRice = $summary['rice']['Harvest (kg)'])
<section class="panel trend" aria-labelledby="rice-harvest-comparison">
    <h2 id="rice-harvest-comparison">Rice harvest comparison</h2>
    @if ($previous !== null && $summary['rice']['Records'] > 0)
        @php($change = round($currentRice - $previous, 2))
        <p>{{ $change > 0 ? 'Increased' : ($change < 0 ? 'Decreased' : 'No change') }}{{ $change != 0 ? ' by '.number_format(abs($change), 2).' kg' : '' }} compared with the previous {{ $quarter ? 'quarter' : 'year' }}.</p>
        @foreach (['Current period' => $currentRice, 'Previous period' => $previous] as $label => $amount)
            <div class="bar-row"><span>{{ $label }}</span><meter min="0" max="{{ max(1, $currentRice, $previous) }}" value="{{ $amount }}">{{ $amount }}</meter><strong>{{ number_format($amount, 2) }} kg</strong></div>
        @endforeach
    @else
        <p>Record harvests in both periods to see the change.</p>
    @endif
</section>
