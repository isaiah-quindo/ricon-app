<div class="bg-white border border-gray-200 rounded-2xl overflow-hidden">

    <div class="flex border-b border-gray-200/60 overflow-x-auto">
        @foreach(['Your Details', 'Your Experience', 'Roles and Why'] as $i => $label)
        <div class="vol-cp flex-1 min-w-[110px] px-4 py-4 border-r border-gray-200/60 last:border-r-0 text-sm font-semibold uppercase tracking-wide text-gray-500">
            <span class="block font-black text-lg mb-1">{{ $i + 1 }}</span>{{ $label }}
        </div>
        @endforeach
    </div>

    <form id="volForm" novalidate class="p-6 md:p-9">

        {{-- Step 1: Your details --}}
        <div class="vol-step">
            <h3 class="text-orange-700 text-sm font-bold uppercase tracking-wider border-b border-gray-200/60 pb-2.5 mb-6">Your Details</h3>

            @if($pickedRole)
            <p class="text-gray-600 text-lg mb-4">You picked <strong class="text-gray-900">{{ $pickedRole->name }}</strong>. You can change it or add more roles in step 3.</p>
            @endif

            @auth
            <div class="flex items-center justify-between gap-4 mb-2">
                <p class="text-gray-900 font-semibold">Applying as</p>
                <button type="submit" form="volLogout" class="text-orange-700 font-semibold hover:underline">Not you? Log out</button>
            </div>
            @include('volunteer.partials.account', ['class' => 'mb-6'])
            @else
            <p class="text-gray-600 text-lg mb-6">This also creates your volunteer account, so you can check on your application. Already have one? <a href="{{ route('login') }}" class="text-orange-700 hover:underline">Log in</a>.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-5">
                @include('volunteer.partials.text', ['name' => 'first_name', 'label' => 'First Name', 'required' => true, 'max' => 100, 'autocomplete' => 'given-name', 'error' => 'Enter your first name.'])
                @include('volunteer.partials.text', ['name' => 'last_name', 'label' => 'Last Name', 'required' => true, 'max' => 100, 'autocomplete' => 'family-name', 'error' => 'Enter your last name.'])
                <div class="sm:col-span-2">
                    @include('volunteer.partials.text', ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'error' => 'Enter a valid email address.'])
                </div>
                @include('volunteer.partials.text', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'required' => true, 'min' => 8, 'autocomplete' => 'new-password', 'error' => 'Use at least 8 characters.'])
                @include('volunteer.partials.text', ['name' => 'password_confirmation', 'label' => 'Confirm Password', 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'error' => 'The passwords do not match.'])
            </div>
            @endauth

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                @include('volunteer.partials.text', ['name' => 'mobile_number', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'min' => 7, 'max' => 50, 'autocomplete' => 'tel', 'value' => $last?->mobile_number, 'error' => 'Enter your mobile number.'])
                @include('volunteer.partials.text', ['name' => 'city_province', 'label' => 'City / Province', 'required' => true, 'value' => $last?->city_province, 'error' => 'Enter your city or province.'])
                @include('volunteer.partials.select', ['name' => 'shirt_size', 'label' => 'Shirt Size', 'required' => true, 'value' => $last?->shirt_size])
            </div>
        </div>

        {{-- Step 2: Your experience --}}
        <div class="vol-step hidden">
            <h3 class="text-orange-700 text-sm font-bold uppercase tracking-wider border-b border-gray-200/60 pb-2.5 mb-6">Running and Event Experience</h3>

            @include('volunteer.partials.options', ['name' => 'running_experience', 'label' => 'Running Experience', 'required' => true])

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-6">
                @include('volunteer.partials.select', ['name' => 'years_running', 'label' => 'Years of Running Experience', 'required' => true])
                @include('volunteer.partials.select', ['name' => 'longest_trail_run', 'label' => 'Longest Trail Run Completed'])
                @include('volunteer.partials.select', ['name' => 'longest_distance', 'label' => 'Longest Distance (Any Discipline)'])
            </div>

            @include('volunteer.partials.options', ['name' => 'previous_event_experience', 'label' => 'Previous Race / Event Experience'])
            @include('volunteer.partials.options', ['name' => 'previous_volunteer_roles', 'label' => 'Previous Volunteer / Event Roles'])
            <div class="mb-6">
                @include('volunteer.partials.text', ['name' => 'previous_roles_other', 'label' => 'Other Previous Roles'])
            </div>
            @include('volunteer.partials.options', ['name' => 'skills_certifications', 'label' => 'Skills and Certifications'])
            @include('volunteer.partials.options', ['name' => 'physical_readiness', 'label' => 'Physical and Outdoor Readiness'])
        </div>

        {{-- Step 3: Roles and why --}}
        <div class="vol-step hidden">
            <h3 class="text-orange-700 text-sm font-bold uppercase tracking-wider border-b border-gray-200/60 pb-2.5 mb-6">Roles and Why</h3>

            <fieldset class="vol-field mb-6" data-group="preferred_roles" data-required data-max="{{ config('volunteer.max_preferred_roles') }}">
                <legend class="block text-lg font-semibold text-gray-900 mb-1.5">Roles You're Interested In <span class="text-orange-700">*</span></legend>
                <p class="text-sm text-gray-500 mb-2" aria-live="polite">Select up to 3. Your role is assigned later, for each race. <span id="volRoleCount">0</span> of 3 selected.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    @foreach($roles as $role)
                    <label class="vol-option"><input type="checkbox" value="{{ $role->id }}" @checked($pickedRole?->is($role))>{{ $role->name }}</label>
                    @endforeach
                </div>
                <p class="vol-error" role="alert">Choose at least one role.</p>
            </fieldset>

            <div class="vol-field mb-5">
                <label for="vol_motivation" class="block text-lg font-semibold text-gray-900 mb-1.5">Why do you want to volunteer? <span class="text-orange-700">*</span></label>
                <textarea id="vol_motivation" name="motivation" rows="4" maxlength="600" required class="vol-input" placeholder="e.g. A volunteer handed me soup at km 70 on my first ultra. I want to be that person for someone."></textarea>
                <p class="vol-error" role="alert">Tell us why you want to volunteer.</p>
            </div>
            <div class="vol-field mb-5">
                <label for="vol_contribution" class="block text-lg font-semibold text-gray-900 mb-1.5">What would you bring to the crew? <span class="text-sm font-normal text-gray-500">(optional)</span></label>
                <textarea id="vol_contribution" name="contribution" rows="3" maxlength="400" class="vol-input" placeholder="e.g. I speak Ilocano, I drive, I have first aid training, I stay calm at 3am."></textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                @include('volunteer.partials.select', ['name' => 'heard_from', 'label' => 'How did you hear about us?', 'required' => true])
                @include('volunteer.partials.text', ['name' => 'placement_notes', 'label' => 'Anything that helps us place you?', 'placeholder' => 'e.g. no night shifts'])
            </div>
        </div>

        <p id="volSubmitError" class="hidden mt-6 text-lg text-red-700" role="alert"></p>

        <div class="flex items-center justify-between mt-8 pt-6 border-t border-gray-200/60">
            <button type="button" id="volBtnBack"
                class="py-3 px-6 text-lg font-bold rounded-lg border border-gray-300 text-gray-900 hover:border-gray-900 disabled:opacity-30 disabled:cursor-not-allowed disabled:hover:border-gray-300 transition-colors">
                Back
            </button>
            <span id="volStepStatus" class="hidden sm:inline text-sm font-semibold uppercase tracking-wide text-gray-500"></span>
            <button type="submit" id="volBtnNext"
                class="py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 disabled:opacity-60 transition-colors">
                Next
            </button>
        </div>
    </form>

    <div id="volDone" class="hidden p-9 md:p-12 text-center" tabindex="-1">
        <div class="w-12 h-12 rounded-full bg-orange-50 text-orange-700 flex items-center justify-center mx-auto mb-5"><x-heroicon-o-check class="stroke-2 w-6 h-6" /></div>
        <h3 class="text-gray-900 font-bold text-xl mb-2">Application Received</h3>
        <p class="text-gray-600 max-w-md mx-auto mb-6 text-lg leading-relaxed">Thanks for stepping up. Our volunteer team reads every application.
            <span id="volVerifyNote" class="hidden">Check your inbox, including spam, and click the link to verify your email. Then you can follow your application.</span></p>
        <a href="{{ route('dashboard') }}" class="inline-flex py-3 px-6 text-lg font-bold rounded-lg bg-orange-600 text-white hover:bg-orange-700 transition-colors">View My Application</a>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('volForm');
    var steps = Array.from(form.querySelectorAll('.vol-step'));
    var tabs = Array.from(document.querySelectorAll('.vol-cp'));
    var btnBack = document.getElementById('volBtnBack');
    var btnNext = document.getElementById('volBtnNext');
    var submitError = document.getElementById('volSubmitError');
    var current = 0;
    var sending = false;

    function render() {
        steps.forEach(function (s, i) { s.classList.toggle('hidden', i !== current); });
        tabs.forEach(function (tab, i) {
            tab.classList.toggle('text-orange-700', i === current);
            tab.classList.toggle('text-green-700', i < current);
            tab.classList.toggle('text-gray-500', i > current);
        });
        btnBack.disabled = sending || current === 0;
        btnNext.disabled = sending;
        btnNext.textContent = sending ? 'Sending…' : (current === steps.length - 1 ? 'Send Application' : 'Next');
        document.getElementById('volStepStatus').textContent = 'Step ' + (current + 1) + ' of ' + steps.length;
    }

    function goTo(index) {
        current = index;
        render();
        document.getElementById('apply').scrollIntoView({ behavior: 'smooth' });
    }

    function checked(group) { return Array.from(group.querySelectorAll('input:checked')); }

    function isValid(field) {
        if (field.type === 'checkbox') return !field.required || field.checked;
        if (field.name === 'password_confirmation') return field.value !== '' && field.value === form.elements.password.value;
        if (field.required && !field.value.trim()) return false;
        // The browser only checks minlength on typed text, so check it here too.
        if (field.minLength > 0 && field.value.length < field.minLength) return false;
        return field.checkValidity();
    }

    // Shows or clears one question's error message.
    function checkField(wrapper) {
        var ok = wrapper.hasAttribute('data-group')
            ? (!wrapper.hasAttribute('data-required') || checked(wrapper).length > 0)
            : isValid(wrapper.querySelector('input, select, textarea'));
        wrapper.classList.toggle('vol-field-invalid', !ok);
        return ok;
    }

    // Once a question shows an error, clear it as soon as the answer is fixed.
    form.addEventListener('input', function () {
        form.querySelectorAll('.vol-field-invalid').forEach(checkField);
    });

    function stepIsValid(step) {
        var firstInvalid = null;
        step.querySelectorAll('.vol-field').forEach(function (wrapper) {
            if (!checkField(wrapper) && !firstInvalid) firstInvalid = wrapper.querySelector('input, select, textarea');
        });
        if (firstInvalid) firstInvalid.focus();
        return !firstInvalid;
    }

    // Only 3 roles can be picked: the rest switch off once 3 are ticked.
    var roles = form.querySelector('[data-group="preferred_roles"]');
    function syncRoles() {
        var count = checked(roles).length;
        document.getElementById('volRoleCount').textContent = count;
        roles.querySelectorAll('input').forEach(function (cb) {
            cb.disabled = !cb.checked && count >= Number(roles.dataset.max);
        });
    }
    roles.addEventListener('change', syncRoles);

    function payload() {
        var data = {};
        Array.from(form.elements).forEach(function (el) {
            if (el.name) data[el.name] = el.type === 'checkbox' ? el.checked : el.value;
        });
        form.querySelectorAll('[data-group]').forEach(function (group) {
            data[group.dataset.group] = checked(group).map(function (cb) { return cb.value; });
        });
        return data;
    }

    function showError(message) {
        submitError.textContent = message;
        submitError.classList.toggle('hidden', !message);
    }

    // Opens the step holding the first field the server refused.
    function showServerErrors(errors) {
        var key = Object.keys(errors)[0].split('.')[0];
        var field = form.querySelector('[name="' + key + '"], [data-group="' + key + '"]');
        var index = field ? steps.indexOf(field.closest('.vol-step')) : -1;
        if (index >= 0 && index !== current) goTo(index);
        showError(Object.values(errors)[0][0]);
    }

    async function send() {
        sending = true;
        render();
        try {
            var res = await fetch(@json(route('volunteer.apply.store')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify(payload()),
            });
            if (res.status === 422) return showServerErrors((await res.json()).errors);
            if (res.status === 429) return showError('Too many attempts. Please wait a minute and try again.');
            if (res.status === 419) return showError('This page has expired. Please refresh it and try again.');
            if (!res.ok) return showError('Something went wrong. Please try again.');

            var json = await res.json();
            document.getElementById('volVerifyNote').classList.toggle('hidden', !json.verify_email);
            form.classList.add('hidden');
            var done = document.getElementById('volDone');
            done.classList.remove('hidden');
            done.focus();
        } catch (e) {
            showError('Something went wrong. Please check your connection and try again.');
        } finally {
            sending = false;
            render();
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (sending) return;
        showError('');
        if (!stepIsValid(steps[current])) return;
        if (current < steps.length - 1) goTo(current + 1); else send();
    });
    btnBack.addEventListener('click', function () { showError(''); goTo(current - 1); });

    syncRoles();
    render();
})();
</script>
