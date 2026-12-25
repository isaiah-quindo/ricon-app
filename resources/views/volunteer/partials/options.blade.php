{{-- A "select all that apply" question. $name, $label, optional $required --}}
<fieldset class="vol-field mb-6" data-group="{{ $name }}" @if($required ?? false) data-required @endif>
    <legend class="block text-lg font-semibold text-gray-900 mb-1.5">{{ $label }} @if($required ?? false)<span class="text-orange-700">*</span>@endif</legend>
    <p class="text-sm text-gray-500 mb-2">Select all that apply.</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        @foreach($options[$name] as $option)
        <label class="vol-option"><input type="checkbox" value="{{ $option }}">{{ $option }}</label>
        @endforeach
    </div>
    <p class="vol-error" role="alert">Select at least one option.</p>
</fieldset>
