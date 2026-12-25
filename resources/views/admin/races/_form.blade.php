{{-- Race details. $race (unsaved when creating), $action, $cancel, $button --}}
@php
$localTime = fn ($time) => $time?->timezone(\App\Models\Race::TIMEZONE)->format('Y-m-d\TH:i');
$locked = $race->exists && $race->isWaiverLocked();
$textarea = 'w-full rounded-lg border text-sm px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent';
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="max-w-3xl space-y-6">
    @csrf
    @if($race->exists) @method('PUT') @endif

    <section class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="text-base font-semibold text-gray-800 mb-5">Race</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('admin.races._field', ['name' => 'name', 'label' => 'Name', 'value' => $race->name, 'required' => true])
            @if($race->exists)
            <div>
                <p class="text-sm font-medium text-gray-700 mb-1.5">Form address</p>
                <p class="text-sm text-gray-600 py-2.5 break-all">/register/{{ $race->slug }}</p>
            </div>
            @else
            @include('admin.races._field', ['name' => 'slug', 'label' => 'Form address', 'placeholder' => 'e.g. tgc-100-2027', 'hint' => "Comes after /register/. Left empty, it's made from the name. It can't be changed later."])
            @endif
            @include('admin.races._field', ['name' => 'starts_on', 'label' => 'Start date', 'type' => 'date', 'value' => $race->starts_on?->format('Y-m-d'), 'required' => true])
            @include('admin.races._field', ['name' => 'ends_on', 'label' => 'End date', 'type' => 'date', 'value' => $race->ends_on?->format('Y-m-d'), 'hint' => 'Leave empty for a one day race.'])
            @include('admin.races._field', ['name' => 'location', 'label' => 'Location', 'value' => $race->location])
            @include('admin.races._field', ['name' => 'contact_email', 'label' => 'Contact email', 'type' => 'email', 'value' => $race->contact_email, 'required' => true, 'hint' => 'Shown to runners on the form and in emails.'])
            @include('admin.races._image', ['name' => 'logo', 'label' => 'Logo', 'url' => $race->logo_url, 'hint' => 'Shown on a dark background. Without one, the name is shown.'])
        </div>
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="text-base font-semibold text-gray-800 mb-1">Registration dates</h2>
        <p class="text-sm text-gray-500 mb-5">Optional, in Philippine time. They only count while the race is set to open.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('admin.races._field', ['name' => 'registration_opens_at', 'label' => 'Opens', 'type' => 'datetime-local', 'value' => $localTime($race->registration_opens_at)])
            @include('admin.races._field', ['name' => 'registration_closes_at', 'label' => 'Closes', 'type' => 'datetime-local', 'value' => $localTime($race->registration_closes_at)])
            @include('admin.races._field', ['name' => 'runner_edits_until', 'label' => 'Runners can edit details until', 'type' => 'date', 'value' => $race->runner_edits_until?->format('Y-m-d'), 'hint' => 'Mobile number, shirt size and emergency contact. If empty, ' . \App\Models\Race::RUNNER_EDIT_DAYS . ' days before the race. Set it before you order shirts.'])
        </div>
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-6">
        <h2 class="text-base font-semibold text-gray-800 mb-1">Payment</h2>
        <p class="text-sm text-gray-500 mb-5">Where runners send their entry fee. Check the account number carefully.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            @include('admin.races._field', ['name' => 'payment_bank', 'label' => 'Bank', 'value' => $race->payment_bank])
            @include('admin.races._field', ['name' => 'payment_account_name', 'label' => 'Account name', 'value' => $race->payment_account_name])
            @include('admin.races._field', ['name' => 'payment_account_number', 'label' => 'Account number', 'value' => $race->payment_account_number])
            @include('admin.races._image', ['name' => 'payment_qr', 'label' => 'QR code', 'url' => $race->payment_qr_url, 'hint' => 'If you change the account number, upload its QR code too. The old one is dropped.'])
        </div>
    </section>

    <section class="bg-white rounded-xl border border-gray-200 p-6 space-y-5">
        <div>
            <h2 class="text-base font-semibold text-gray-800 mb-1">Waiver and rules</h2>
            <p class="text-sm text-gray-500">Runners must agree to both. For formatting, start a line with ### for a heading or - for a bullet, and write [text](https://address) for a link.</p>
        </div>
        <div>
            <label for="waiver" class="block text-sm font-medium text-gray-700 mb-1.5">Waiver</label>
            @if($locked)
            <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3.5 py-2.5 mb-2">Locked, because runners have already agreed to this text.</p>
            @endif
            <textarea id="waiver" name="waiver" rows="14" @disabled($locked) class="{{ $textarea }} {{ $errors->has('waiver') ? 'border-red-400' : 'border-gray-200' }} disabled:bg-gray-50 disabled:text-gray-500">{{ $locked ? $race->waiver : old('waiver', $race->waiver) }}</textarea>
            @unless($race->exists)<p class="text-xs text-gray-500 mt-1">This is a general starting text. Have someone qualified review it for this race.</p>@endunless
            @error('waiver')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="rules" class="block text-sm font-medium text-gray-700 mb-1.5">Rules</label>
            <textarea id="rules" name="rules" rows="10" class="{{ $textarea }} {{ $errors->has('rules') ? 'border-red-400' : 'border-gray-200' }}">{{ old('rules', $race->rules) }}</textarea>
            @error('rules')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="px-5 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">{{ $button }}</button>
        <a href="{{ $cancel }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</a>
    </div>
</form>
