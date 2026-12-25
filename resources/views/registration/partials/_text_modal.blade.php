{{-- A long text the runner agrees to. $flag: Alpine property that opens it, $heading, $html (from Race, already safe). --}}
<div
    x-show="{{ $flag }}"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4"
    @keydown.escape.window="{{ $flag }} = false">
    <div
        class="absolute inset-0 bg-black/70 backdrop-blur-sm"
        @click="{{ $flag }} = false"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"></div>

    <div
        class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[80vh] sm:max-h-[90vh] flex flex-col"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95">

        <div class="flex items-center justify-between px-4 py-3 sm:px-6 sm:py-4 border-b border-gray-100 flex-shrink-0">
            <div>
                <h2 class="text-base font-bold text-gray-900">{{ $heading }}</h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ $race->name }}</p>
            </div>
            <button type="button" @click="{{ $flag }} = false"
                class="text-gray-400 hover:text-gray-600 transition-colors p-1 rounded-lg hover:bg-gray-100"
                aria-label="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="overflow-y-auto px-4 py-4 sm:px-6 sm:py-5 race-text text-sm text-gray-700 leading-relaxed flex-1">

            {!! $html !!}
        </div>

        <div class="px-4 py-3 sm:px-6 sm:py-4 border-t border-gray-100 flex-shrink-0 flex items-center justify-end gap-3">
            <button type="button" @click="{{ $flag }} = false"
                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                Close
            </button>
            <button type="button" @click="{{ $flag }} = false"
                class="px-4 py-2 text-sm font-medium text-white bg-orange-600 hover:bg-orange-700 rounded-lg transition-colors">
                I Have Read &amp; Understood
            </button>
        </div>
    </div>
</div>
