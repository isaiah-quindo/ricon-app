@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'px-4 py-3 border-gray-400 text-gray-900 focus:border-orange-600 focus:ring-orange-600 rounded-lg']) }}>
