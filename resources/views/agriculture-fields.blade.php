@php
    $details = isset($entry) ? json_decode($entry->details, true) : [];
    $selectedCrop = $details['crop'] ?? $crop ?? null;
    $fields = $livestockRegister === null ? config('agriculture')[$sector][3] : $livestockRegisters[$livestockRegister][1];
    if ($sector === 'high-value-crops' && $selectedCrop !== null) {
        $fields['commodity'][0] = config('agriculture.high-value-crops')[5][$selectedCrop];
        if ($crop !== null && !$monthlyAccomplished) {
            unset($fields['remarks']);
        }
    }
    $date = now('Asia/Manila');
    if ($livestockRegister !== null && $date->year !== $year) {
        $date->setDate($year, 1, 1);
    }
    $dateLabel = match ($livestockRegister) {
        'routine-services' => 'Service date',
        'vaccination' => 'Vaccination date',
        'poultry-farms' => 'Reporting date',
        default => match ($sector) { 'livestock' => 'Loading date', 'rice' => 'Harvest date', 'corn' => 'Planting date', 'high-value-crops' => 'Production date', 'vaccine' => 'Vaccination date', 'fisheries' => 'Distribution date', 'farmers' => 'Date of Register', default => 'Registration date' },
    };
@endphp
@if ($livestockRegister !== null)<input type="hidden" name="register" value="{{ $livestockRegister }}">@endif
@if ($sector === 'fertilizer')
    <input type="hidden" name="record_date" value="{{ $entry->record_date ?? $date->toDateString() }}">
    <label>{{ $fields['collected_at'][0] }}
        <input name="collected_at" type="date" value="{{ $details['collected_at'] ?? '' }}">
    </label>
@else
    <label>{{ $dateLabel }}
        <input name="record_date" type="date" value="{{ $entry->record_date ?? ($plantingMonth?->toDateString() ?? $date->toDateString()) }}" required>
    </label>
@endif
@foreach ($fields as $key => $definition)
    @php
        [$label, $rule] = $definition;
        $isLandArea = ($definition[2] ?? null) === 'land-area';
        $label = $isLandArea ? str_replace(' (ha)', '', $label) : $label;
    @endphp
    @continue($sector === 'fertilizer' && in_array($key, ['bags_remaining', 'collected_at'], true))
    @if ($sector === 'high-value-crops' && $key === 'expenses')
        <label>Gross income (PHP) <output class="crop-income" data-crop-gross>—</output></label>
    @endif
    @if ($sector === 'high-value-crops' && $key === 'crop' && $selectedCrop !== null)
        <input type="hidden" name="crop" value="{{ $selectedCrop }}">
        @continue
    @endif
    @continue($sector === 'high-value-crops' && $key === 'expansion' && $selectedCrop !== null && $selectedCrop !== 'banana')
    @continue($key === 'vegetable_type' && $selectedCrop !== null && $selectedCrop !== 'vegetable')
    @php
        $isDecimal = str_contains($rule, '|numeric');
        $isNumber = $isDecimal || str_contains($rule, '|integer');
        $minimum = preg_match('/\|min:(\d+)/', $rule, $minimumRule) ? $minimumRule[1] : 0;
    @endphp
    @if ($isLandArea)<div class="land-area-field">@endif
    <label>{{ $label }}
    @if ($sector === 'high-value-crops' && $key === 'frequency')
        <br><small>(Monthly)</small>
    @endif
    @if ($key === 'crop')
        <select name="crop" required>
            <option value="">Select a crop</option>
            @foreach ($cropLabels as $cropKey => $cropLabel)
                <option value="{{ $cropKey }}">{{ $cropLabel }}</option>
            @endforeach
        </select>
    @elseif ($key === 'barangay' || ($key === 'area' && $sector !== 'farmers'))
        @include('agriculture-barangay-select', [
            'field' => $key,
            'selected' => $details[$key] ?? ($sector === 'high-value-crops' ? $barangay : ''),
            'required' => str_starts_with($rule, 'required'),
            'placeholder' => 'Select a barangay',
        ])
    @elseif (in_array($key, ['government', 'sex', 'animal_sex'], true))
        <select name="{{ $key }}" @if ($key === 'government') required @endif>
            <option value="">{{ $key === 'government' ? 'Select Yes or No' : 'Unspecified' }}</option>
            @foreach ($key === 'government' ? ['Yes' => 'Yes', 'No' => 'No'] : ['M' => 'Male', 'F' => 'Female'] as $option => $optionLabel)
                <option value="{{ $option }}" @selected(($details[$key] ?? '') === $option)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($key === 'status')
        @if ($sector === 'fertilizer')
            <input value="{{ $details['status'] ?? 'Pending' }}" readonly aria-label="Collection status (calculated on save)">
        @else
            <select name="status">@foreach (['Pending', 'Collected'] as $status)
                <option @selected(($details['status'] ?? 'Pending') === $status)>{{ $status }}</option>
            @endforeach</select>
        @endif
    @elseif ($sector === 'high-value-crops' && $key === 'frequency')
        @php($frequencyOptionsId = 'harvest-frequency-'.($entry->id ?? 'new-'.($crop ?? 'all')))
        <input name="frequency" value="{{ $details['frequency'] ?? '' }}" list="{{ $frequencyOptionsId }}"
            pattern="Monthly|[0-9]+" title="Enter a whole number or select Monthly" placeholder="Whole number or Monthly" required>
        <datalist id="{{ $frequencyOptionsId }}">
            <option value="Monthly"></option>
        </datalist>
    @elseif ($key === 'season')
        <select name="season">
            <option value="">Unspecified</option>
            @foreach (['Wet', 'Dry'] as $season)
                <option @selected(($details[$key] ?? null) === $season)>{{ $season }}</option>
            @endforeach
        </select>
    @elseif ($key === 'crop_type')
        <select name="crop_type">
            <option value="">Select a crop</option>
            @foreach (['Rice', 'Corn'] as $cropType)
                <option value="{{ $cropType }}" @selected(($details['crop_type'] ?? '') === $cropType)>{{ $cropType }}</option>
            @endforeach
        </select>
    @elseif ($sector === 'fertilizer' && $key === 'type')
        <select name="type" required>
            <option value="">Select fertilizer type</option>
            @foreach (config('agriculture.fertilizer')[4] as $fertilizerType)
                <option value="{{ $fertilizerType }}" @selected(($details['type'] ?? '') === $fertilizerType)>{{ $fertilizerType }}</option>
            @endforeach
        </select>
    @elseif (in_array($key, ['assets', 'remarks'], true))
        <textarea name="{{ $key }}" maxlength="500">{{ $details[$key] ?? '' }}</textarea>
    @else
        <input name="{{ $key }}" value="{{ $sector === 'fertilizer' && $key === 'quantity' ? 5 : ($details[$key] ?? match (true) {
            $key === 'deaths' => 0,
            $key === 'bags_collected' => (($details['status'] ?? null) === 'Collected' ? ($details['quantity'] ?? 0) : 0),
            default => '',
        }) }}"
            type="{{ match(true) { $key === 'unloaded_at' => 'datetime-local', in_array($key, ['birth_date', 'animal_birth_date'], true) => 'date', $isNumber => 'number', default => 'text' } }}"
            @if ($sector === 'fertilizer' && $key === 'quantity') min="5" max="5" readonly
            @elseif ($isNumber) min="{{ $minimum }}" @endif
            @if ($isDecimal) step="any" @endif
            @if (!$isLandArea && preg_match('/\|max:(\d+)/', $rule, $limit)) {{ str_contains($rule, '|string') ? 'maxlength' : 'max' }}="{{ $limit[1] }}" @endif
            @if (str_starts_with($rule, 'required')) required @endif>
    @endif
    </label>
    @if ($isLandArea)
        @include('agriculture-area-unit', ['field' => $key, 'label' => $label])
        </div>
    @endif
    @if ($sector === 'high-value-crops' && $key === 'expenses')
        <label>Net income (PHP) <output class="crop-income" data-crop-net>—</output></label>
    @endif
@endforeach
