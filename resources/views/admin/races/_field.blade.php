{{-- One input. $name, $label, optional $type, $value, $required, $hint, $placeholder --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700 mb-1.5">{{ $label }} @if($required ?? false)<span class="text-red-500">*</span>@endif</label>
    <input type="{{ $type ?? 'text' }}" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $value ?? '') }}"
        @required($required ?? false) placeholder="{{ $placeholder ?? '' }}"
        class="w-full rounded-lg border {{ $errors->has($name) ? 'border-red-400' : 'border-gray-200' }} text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent" />
    @isset($hint)<p class="text-xs text-gray-500 mt-1">{{ $hint }}</p>@endisset
    @error($name)<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
</div>
