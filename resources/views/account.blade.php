@extends('layouts.account')
@section('title', $person ? 'My Details' : 'My Account')

@section('content')
@php
// Not $max: the text partial reads that as a character limit.
$maxRoles = config('volunteer.max_preferred_roles');
$picked = (array) old('preferred_roles', $person?->preferredRoles->pluck('id')->all());
$button = 'w-full sm:w-auto mt-8 py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors';
@endphp
<section>
    <div class="mx-auto px-6 sm:px-8" style="max-width:900px;">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 -ml-1 py-1 text-base font-medium text-gray-600 hover:text-orange-700 mb-5 transition-colors">
            <x-heroicon-o-chevron-left class="stroke-2 w-5 h-5" /> Back
        </a>
        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-3">{{ $person ? 'My details' : 'My account' }}</h1>
        <p class="text-gray-600 text-lg mb-8">You log in with <strong class="text-gray-900 [overflow-wrap:anywhere]">{{ $user->email }}</strong>. To change your name or email, write to <a href="mailto:partnership@ricon.ph" class="text-orange-700 font-semibold hover:underline">partnership@ricon.ph</a>.</p>

        @foreach([$errors->getBag('default'), $errors->getBag('updatePassword')] as $bag)
        @if($bag->any())
        <div role="alert" class="rounded-xl bg-red-50 border border-red-200 text-red-800 text-lg p-4 mb-6">
            @foreach(array_unique($bag->all()) as $error)<p>{{ $error }}</p>@endforeach
        </div>
        @endif
        @endforeach
        @if(session('success'))
        <p role="status" class="rounded-xl border bg-green-50 border-green-200 text-green-800 text-lg font-semibold p-4 mb-6">{{ session('success') }}</p>
        @endif
        @if(session('status') === 'password-updated')
        <p role="status" class="rounded-xl border bg-green-50 border-green-200 text-green-800 text-lg font-semibold p-4 mb-6">Your password is changed.</p>
        @endif

        {{-- Volunteers only. --}}
        @if($person)
        <section class="bg-white border border-gray-200 rounded-2xl p-6 md:p-9 mb-8 flex flex-wrap items-center gap-6">
            <x-avatar :user="$user" class="w-24 h-24 text-4xl" />
            <div class="flex-1 min-w-56">
                <h2 class="text-gray-900 font-bold text-2xl">Your photo</h2>
                <p class="text-gray-600 mt-1 mb-4">A clear photo of your face helps us recognize you on race day. Only you and the RiCON team can see it.</p>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                    <form id="photo-form" method="POST" action="{{ route('volunteer.photo.update') }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <label class="inline-block py-2 px-4 rounded-lg border border-gray-300 text-gray-900 font-semibold cursor-pointer hover:border-gray-900 focus-within:ring-2 focus-within:ring-orange-600 transition-colors">
                            <span data-label>{{ $user->avatarUrl() ? 'Change Photo' : 'Add Photo' }}</span>
                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        </label>
                    </form>
                    @if($user->avatarUrl())
                    <form method="POST" action="{{ route('volunteer.photo.destroy') }}" data-confirm="Remove your photo?" data-confirm-message="We'll show your initials instead." data-confirm-label="Remove Photo" data-confirm-tone="red">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-gray-600 font-semibold hover:text-gray-900 hover:underline">Remove photo</button>
                    </form>
                    @endif
                </div>
                <p id="photo-error" role="alert" class="text-red-700 mt-3 empty:hidden"></p>
            </div>
        </section>

        <form method="POST" action="{{ route('volunteer.details.update') }}" class="bg-white border border-gray-200 rounded-2xl p-6 md:p-9 mb-8">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-9">
                @include('volunteer.partials.text', ['name' => 'mobile_number', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'min' => 7, 'max' => 50, 'autocomplete' => 'tel', 'value' => old('mobile_number', $person->mobile_number)])
                @include('volunteer.partials.text', ['name' => 'city_province', 'label' => 'City / Province', 'required' => true, 'value' => old('city_province', $person->city_province)])
                @if($person->shirt_size)<p class="md:col-span-2 text-gray-600">Your shirt size is {{ $person->shirt_size }}. You can't change it here because we order shirts ahead of time.</p>@endif
            </div>
            <fieldset data-max="{{ $maxRoles }}">
                <legend class="text-lg font-semibold text-gray-900">Roles you're interested in <span class="text-orange-700">*</span></legend>
                <p class="text-gray-600 mt-1 mb-4">Choose up to {{ $maxRoles }}. This doesn't change races you've already applied for.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($roles as $role)
                    <label class="vol-option"><input type="checkbox" name="preferred_roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $picked))>{{ $role->name }}</label>
                    @endforeach
                </div>
            </fieldset>
            <button type="submit" class="{{ $button }}">Save Details</button>
        </form>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="bg-white border border-gray-200 rounded-2xl p-6 md:p-9">
            @csrf
            @method('PUT')
            <h2 class="text-gray-900 font-bold text-2xl mb-6">Change password</h2>
            {{-- Tells password managers which account this is. --}}
            <input type="text" value="{{ $user->email }}" autocomplete="username" readonly hidden>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="md:col-span-2 md:max-w-[calc(50%-0.75rem)]">
                    @include('volunteer.partials.text', ['name' => 'current_password', 'label' => 'Current Password', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'value' => ''])
                </div>
                @include('volunteer.partials.text', ['name' => 'password', 'label' => 'New Password', 'type' => 'password', 'required' => true, 'min' => 8, 'autocomplete' => 'new-password', 'value' => ''])
                @include('volunteer.partials.text', ['name' => 'password_confirmation', 'label' => 'New Password Again', 'type' => 'password', 'required' => true, 'min' => 8, 'autocomplete' => 'new-password', 'value' => ''])
            </div>
            <button type="submit" class="{{ $button }}">Change Password</button>
        </form>
    </div>
</section>
@include('volunteer.partials.max_options')
@include('volunteer.partials.styles')
@endsection

@if($person)
@push('scripts')
<script>
    // Phone photos are often bigger than the server accepts. This cuts a square from the middle and shrinks it,
    // which also drops the location saved inside the photo, then sends it.
    (() => {
        const form = document.getElementById('photo-form');
        const input = form.elements.photo;
        const label = form.querySelector('[data-label]');
        const error = document.getElementById('photo-error');
        const original = label.textContent;

        input.addEventListener('change', async () => {
            if (! input.files[0]) return;
            error.textContent = '';
            label.textContent = 'Saving...';
            const url = URL.createObjectURL(input.files[0]);
            try {
                const img = new Image();
                img.src = url;
                await img.decode();
                const side = Math.min(img.naturalWidth, img.naturalHeight);
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = Math.min(side, 480);
                const context = canvas.getContext('2d');
                context.fillStyle = '#fff'; // behind transparent pictures
                context.fillRect(0, 0, canvas.width, canvas.height);
                context.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise(done => canvas.toBlob(done, 'image/jpeg', 0.88));
                const files = new DataTransfer();
                files.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
                input.files = files.files;
                form.submit();
            } catch (e) {
                input.value = '';
                label.textContent = original;
                error.textContent = "We couldn't open that photo. Try a JPG or PNG.";
            } finally {
                URL.revokeObjectURL(url);
            }
        });
    })();
</script>
@endpush
@endif
