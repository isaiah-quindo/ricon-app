{{-- Names one row of a stock table: the values picked from every option that runs down --}}
@forelse($values as $value)
@if($value->hex)
<span class="inline-block w-3 h-3 rounded-full border border-gray-300 align-middle mr-1.5" style="background: {{ $value->hex }}"></span>
@endif
<span class="text-gray-800 align-middle">{{ $value->label }}</span>@unless($loop->last)<span class="text-gray-300 mx-1.5">&middot;</span>@endunless
@empty
<span class="text-gray-800">{{ $product->name }}</span>
@endforelse
