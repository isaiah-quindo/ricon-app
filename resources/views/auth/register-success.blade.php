<x-guest-layout heading="Check your email">
    <p class="text-gray-600 leading-relaxed">
        Your account is ready. We sent a link to
        @if(session('email'))<strong class="text-gray-900 break-words">{{ session('email') }}</strong>.@else your email address.@endif
        Click it, then log in to verify your email.
    </p>

    <a href="{{ route('login') }}"
        class="mt-6 w-full inline-flex justify-center items-center px-6 py-3 bg-orange-600 text-white text-lg font-bold rounded-lg hover:bg-orange-700 transition-colors">
        Go to Login
    </a>

    {{-- Guests log in first, then land on the page that sends a new link. --}}
    <p class="mt-6 text-gray-600 leading-relaxed">Can't find it? Check your spam folder, or <a href="{{ route('verification.notice') }}" class="text-orange-700 font-semibold hover:underline">log in to send a new link</a>.</p>
</x-guest-layout>
