{{-- Opened from a race email. $state: create, expired, other-account or invalid --}}
<x-guest-layout :heading="['create' => 'Create your account', 'expired' => 'This link has expired', 'other-account' => 'You\'re logged in to another account', 'invalid' => 'This link doesn\'t work'][$state]">
    @if($state === 'create')
    <p class="text-gray-600 leading-relaxed mb-6">Choose a password to see your races, status and bib number.</p>
    <form method="POST" action="{{ route('runner.account.store') }}">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full bg-gray-100" type="email" :value="$email" readonly autocomplete="username" />
        </div>
        @include('auth._names', ['class' => 'mt-4'])
        <div class="mt-4">
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autofocus autocomplete="new-password" aria-describedby="password-hint" />
            <p id="password-hint" class="mt-1 text-sm text-gray-600">At least 8 characters.</p>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Confirm Password" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <x-primary-button class="w-full mt-6">Create My Account</x-primary-button>
    </form>
    @elseif($state === 'expired')
    <x-auth-session-status class="mb-6" :status="session('status')" />
    <p class="text-gray-600 leading-relaxed">We can send a new link to the same email address.</p>
    <form method="POST" action="{{ route('runner.account.resend') }}" class="mt-6">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <x-primary-button class="w-full">Send a New Link</x-primary-button>
    </form>
    @elseif($state === 'other-account')
    <p class="text-gray-600 leading-relaxed">You're logged in as <strong class="text-gray-900 break-words">{{ auth()->user()->email }}</strong>, but this link is for a different email. Log out, then open the link again.</p>
    <form method="POST" action="{{ route('logout') }}" class="mt-6">
        @csrf
        <x-primary-button class="w-full">Log Out</x-primary-button>
    </form>
    @else
    <p class="text-gray-600 leading-relaxed">Open the link from your email again and make sure it isn't cut off. You can also <a href="{{ route('register') }}" class="text-orange-700 font-semibold hover:underline">create an account</a> with the email you used to register.</p>
    @endif
</x-guest-layout>
