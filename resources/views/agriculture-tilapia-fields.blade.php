@php
    $details = isset($entry) ? json_decode($entry->details, true) : [];
@endphp
<input name="species" type="hidden" value="Tilapia">
<label>Date <input name="record_date" type="date" value="{{ $entry->record_date ?? now('Asia/Manila')->toDateString() }}" required></label>
<label>Barangay
    @include('agriculture-barangay-select', [
        'field' => 'area', 'selected' => $details['area'] ?? '', 'required' => true, 'placeholder' => 'Select a barangay',
    ])
</label>
<label>Farmer name <input name="name" value="{{ $details['name'] ?? '' }}" maxlength="160" required></label>
<label>Transaction
    <select name="transaction" required>
        <option value="">Select a transaction</option>
        @foreach (['Dispersal', 'Sold'] as $transaction)
            <option @selected(($details['transaction'] ?? '') === $transaction)>{{ $transaction }}</option>
        @endforeach
    </select>
</label>
<div class="land-area-field">
    <label>Area <input name="hectares" type="number" min="0" step="any" value="{{ $details['hectares'] ?? '' }}" required></label>
    @include('agriculture-area-unit', ['field' => 'hectares', 'label' => 'Area'])
</div>
<label>Number of fingerlings <input name="quantity" type="number" min="1" max="100000000" value="{{ $details['quantity'] ?? '' }}" required></label>
<label>Fingerlings loaded <input name="fingerlings_loaded" type="number" min="1" max="100000000" value="{{ $details['fingerlings_loaded'] ?? '' }}"></label>
<label>Deaths <input name="deaths" type="number" min="0" max="100000000" value="{{ $details['deaths'] ?? 0 }}"></label>
<label>Gender
    <select name="gender">
        <option value="">Unspecified</option>
        <option value="M" @selected(($details['gender'] ?? '') === 'M')>Male</option>
        <option value="F" @selected(($details['gender'] ?? '') === 'F')>Female</option>
    </select>
</label>
<fieldset class="tilapia-flags">
    <legend>Beneficiary categories</legend>
    @foreach (['ips' => 'IPs', 'four_ps' => '4Ps', 'pwd' => 'PWD', 'osy' => 'OSY', 'elderly' => 'Elderly'] as $key => $label)
        <label><input name="{{ $key }}" type="checkbox" value="Yes" @checked(($details[$key] ?? '') === 'Yes')> {{ $label }}</label>
    @endforeach
</fieldset>
<label>Signature / acknowledgment reference <input name="signature" value="{{ $details['signature'] ?? '' }}" maxlength="160"></label>
