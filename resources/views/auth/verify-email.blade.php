<x-guest-layout heading="Verify your email">
    @if (session('status') === 'verification-link-sent')
        <x-auth-session-status class="mb-6" status="We sent you a new link." />
    @endif

    <p class="text-gray-600 leading-relaxed">We sent a link to <strong class="text-gray-900 break-words">{{ auth()->user()->email }}</strong>. Click it to verify your email and continue.</p>
    <p class="mt-3 text-gray-600 leading-relaxed">Can't find it? Check your spam folder, or send a new link.</p>

    <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
        @csrf
        <x-primary-button class="w-full">Send a New Link</x-primary-button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-orange-700 font-semibold hover:underline">Not you? Log out</button>
    </form>
</x-guest-layout>
