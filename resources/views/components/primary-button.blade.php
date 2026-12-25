<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-6 py-3 rounded-lg font-bold text-lg text-white bg-orange-600 hover:bg-orange-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-orange-600 focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-wait transition-colors']) }}>
    {{ $slot }}
</button>
