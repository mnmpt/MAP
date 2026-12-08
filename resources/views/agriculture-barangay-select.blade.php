<select name="{{ $field }}" data-barangay-select @if ($required) required @endif>
    <option value="">{{ $placeholder }}</option>
    @if (filled($selected) && !in_array($selected, config('barangays'), true))
        <option value="{{ $selected }}" selected>{{ $selected }}</option>
    @endif
    @foreach (config('barangays') as $barangayOption)
        <option value="{{ $barangayOption }}" @selected($selected === $barangayOption)>{{ $barangayOption }}</option>
    @endforeach
</select>
