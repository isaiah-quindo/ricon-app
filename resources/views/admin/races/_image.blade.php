{{-- An image upload with its current picture. $name, $label, $url, optional $hint --}}
<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700 mb-1.5">{{ $label }}</label>
    @if($url)
    <img src="{{ $url }}" alt="Current {{ strtolower($label) }}" class="max-h-32 max-w-full rounded-lg bg-gray-800 p-2 mb-2">
    @endif
    <input type="file" id="{{ $name }}" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-gray-600">
    @if($url && $race->exists)
    <label class="flex items-center gap-2 mt-2 text-sm text-gray-600">
        <input type="checkbox" name="remove_{{ $name }}" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"> Remove
    </label>
    @endif
    @isset($hint)<p class="text-xs text-gray-500 mt-1">{{ $hint }}</p>@endisset
    @error($name)<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
</div>
