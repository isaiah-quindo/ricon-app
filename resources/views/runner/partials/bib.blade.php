{{-- The dark side of a race card: a race bib or a volunteer's role tag. $top, $main (null if not decided yet), $empty (shown instead).
     Undecided ones are a dashed outline, like the membership card under review. --}}
<div class="relative flex-none sm:w-60 flex items-center justify-center p-6 {{ $main ? 'bg-gray-900' : 'bg-gray-100' }}">
    @if($main)<div class="absolute inset-0 bg-cover bg-center opacity-[0.07]" style="background-image: url('/images/pattern-2.svg')"></div>@endif
    <div class="relative w-48 rounded-lg overflow-hidden text-center {{ $main ? 'bg-white shadow-lg' : 'border-2 border-dashed border-gray-400' }}">
        <p class="relative px-6 py-2 text-xs font-bold leading-4 break-words {{ $main ? 'bg-orange-600 text-white' : 'text-gray-600' }}">
            {{-- Pin holes. --}}
            <span aria-hidden="true" class="absolute left-2 top-3 w-2 h-2 rounded-full {{ $main ? 'bg-gray-900' : 'bg-gray-300' }}"></span>
            <span aria-hidden="true" class="absolute right-2 top-3 w-2 h-2 rounded-full {{ $main ? 'bg-gray-900' : 'bg-gray-300' }}"></span>
            {{ $top }}
        </p>
        <p class="min-h-20 px-3 py-3 flex items-center justify-center text-gray-900 break-words {{ $main ? 'font-extrabold leading-tight tabular-nums ' . (mb_strlen($main) > 7 ? 'text-2xl' : 'text-4xl') : 'text-gray-600 font-semibold' }}" @if($main) style="font-family: 'Kufam', sans-serif;" @endif>{{ $main ?? $empty }}</p>
    </div>
</div>
