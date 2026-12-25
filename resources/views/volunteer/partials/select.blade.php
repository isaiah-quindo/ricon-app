{{-- A dropdown question. $name, $label, optional $required, $value --}}
<div class="vol-field">
    <label for="vol_{{ $name }}" class="block text-lg font-semibold text-gray-900 mb-1.5">{{ $label }} @if($required ?? false)<span class="text-orange-700">*</span>@endif</label>
    <select id="vol_{{ $name }}" name="{{ $name }}" @required($required ?? false) class="vol-input">
        <option value="">Select one</option>
        @foreach($options[$name] as $option)
        <option @selected(($value ?? null) === $option)>{{ $option }}</option>
        @endforeach
    </select>
    <p class="vol-error" role="alert">Select an option.</p>
</div>
