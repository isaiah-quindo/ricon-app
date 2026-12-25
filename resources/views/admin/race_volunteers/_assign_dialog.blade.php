{{-- Choose someone's role and the times they'll work. Opened by any [data-assign] button. --}}
@php $times = config('volunteer.times'); @endphp
<dialog id="assign-dialog" aria-labelledby="assign-title" onclick="event.target === this && this.close()" class="w-[calc(100%-2rem)] max-w-2xl rounded-xl shadow-xl backdrop:bg-gray-900/50">
    <form id="assign-form" method="POST" class="p-6" novalidate>
        @csrf
        @method('PATCH')
        <h2 id="assign-title" class="text-base font-semibold text-gray-900"></h2>
        <p class="text-sm text-gray-600 mt-1 mb-5">They'll see this on their volunteer page once you save. No email is sent yet.</p>

        <label for="assign-role" class="block text-xs font-medium text-gray-500 mb-1.5">Role</label>
        <select id="assign-role" name="role" class="w-full rounded-lg border border-gray-200 bg-white text-sm text-gray-700 pl-3 pr-8 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
            <option value="" data-none>No role yet</option>
            @foreach($roles as $role)
            <option value="{{ $role->id }}" data-name="{{ $role->name }}">{{ $role->name }} ({{ $assigned[$role->id] ?? 0 }} of {{ $role->pivot->needed }})</option>
            @endforeach
            <option value="waitlist">Waitlist</option>
        </select>

        <fieldset id="assign-times" class="mt-5">
            <legend class="text-xs font-medium text-gray-500">Times they'll work</legend>
            <p id="assign-hint" class="text-sm text-gray-600 mt-1 mb-3"></p>
            <div class="space-y-4">
                @foreach($race->volunteerDays() as $day)
                <div role="group" aria-label="{{ $day->format('l, F j') }}">
                    <p class="text-sm font-semibold text-gray-900 mb-1.5">{{ $day->format('l, M j') }}</p>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        @foreach($times as $key => [$name, $hours])
                        <label data-slot="{{ $day->toDateString() }} {{ $key }}" class="flex items-start gap-2 p-2.5 rounded-lg border border-gray-200 cursor-pointer hover:border-gray-400 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                            <input type="checkbox" name="schedule[{{ $day->toDateString() }}][]" value="{{ $key }}" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="min-w-0 text-xs leading-5">
                                <span class="block text-sm font-medium text-gray-900">{{ $name }}</span>
                                <span class="block text-gray-600">{{ $hours }}</span>
                                <span data-free class="block font-medium"></span>
                                <span data-people class="block text-gray-600"></span>
                            </span>
                        </label>
                        @endforeach
                    </div>
                </div>
                @endforeach
            </div>
            <p id="assign-error" role="alert" class="text-sm text-red-600 mt-3"></p>
        </fieldset>

        <div class="flex justify-end gap-2 mt-6">
            <button type="button" onclick="this.closest('dialog').close()" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</button>
            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
    (() => {
        const dialog = document.getElementById('assign-dialog');
        const form = document.getElementById('assign-form');
        const role = document.getElementById('assign-role');
        const none = role.querySelector('[data-none]');
        const times = document.getElementById('assign-times');
        const error = document.getElementById('assign-error');
        const counts = {{ Js::from($slotCounts) }}; // role id => "day time" => people working then
        const slots = [...times.querySelectorAll('[data-slot]')];
        let person;

        const refresh = () => {
            const hasRole = role.value && role.value !== 'waitlist';
            times.hidden = times.disabled = !hasRole;
            error.textContent = '';
            if (!hasRole) return;
            const name = role.selectedOptions[0].dataset.name;
            document.getElementById('assign-hint').textContent = (person.free.length ? '' : "They haven't said when they're free, so check with them first. ")
                + `"Assigned" is how many other people have the ${name} role at that time.`;
            slots.forEach(slot => {
                const mine = person.role === role.value && person.schedule.includes(slot.dataset.slot);
                const others = (counts[role.value]?.[slot.dataset.slot] || 0) - (mine ? 1 : 0);
                slot.querySelector('[data-people]').textContent = others + ' assigned';
            });
        };

        document.querySelectorAll('[data-assign]').forEach(button => button.addEventListener('click', () => {
            person = JSON.parse(button.dataset.assign);
            form.action = person.url;
            document.getElementById('assign-title').textContent = 'Assign ' + person.name;
            // Once emailed, they can't silently go back to having no role.
            none.hidden = none.disabled = person.emailed;
            role.value = person.role;
            slots.forEach(slot => {
                const free = person.free.includes(slot.dataset.slot);
                const label = slot.querySelector('[data-free]');
                slot.querySelector('input').checked = person.schedule.includes(slot.dataset.slot);
                label.textContent = !person.free.length ? '' : free ? 'Free' : 'Not free';
                label.classList.toggle('text-green-700', free);
                label.classList.toggle('text-gray-500', !free);
            });
            refresh();
            dialog.showModal();
        }));

        role.addEventListener('change', refresh);
        times.addEventListener('change', () => error.textContent = '');
        form.addEventListener('submit', event => {
            if (times.disabled || slots.some(slot => slot.querySelector('input').checked)) return;
            event.preventDefault();
            error.textContent = 'Choose at least one time.';
        });

        @if(session('assign'))
        document.getElementById('v-' + @json(session('assign')))?.querySelector('[data-assign]')?.click();
        @endif
    })();
</script>
@endpush
