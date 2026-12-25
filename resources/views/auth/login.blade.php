<x-guest-layout heading="Log in">
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-gray-400 text-orange-600 focus:ring-orange-600" name="remember">
                <span class="ms-2 text-gray-600">{{ __('Remember me') }}</span>
            </label>
            <a class="text-orange-700 font-semibold hover:underline" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
        </div>

        <x-primary-button class="w-full mt-6">{{ __('Log in') }}</x-primary-button>
    </form>

    <p class="mt-6 text-center text-gray-600">New here? <a href="{{ route('register') }}" class="text-orange-700 font-semibold hover:underline">Create an account</a></p>
</x-guest-layout>
