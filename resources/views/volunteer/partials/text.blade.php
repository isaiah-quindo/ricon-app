{{-- A one-line question. $name, $label, optional $type, $required, $value, $min, $max, $error, $autocomplete, $placeholder --}}
<div class="vol-field">
    <label for="vol_{{ $name }}" class="block text-lg font-semibold text-gray-900 mb-1.5">{{ $label }} @if($required ?? false)<span class="text-orange-700">*</span>@endif</label>
    <input id="vol_{{ $name }}" type="{{ $type ?? 'text' }}" name="{{ $name }}" value="{{ $value ?? '' }}" maxlength="{{ $max ?? 255 }}"
        @isset($min) minlength="{{ $min }}" @endisset
        @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
        @isset($placeholder) placeholder="{{ $placeholder }}" @endisset
        @required($required ?? false) class="vol-input">
    <p class="vol-error" role="alert">{{ $error ?? 'This field is required.' }}</p>
</div>
