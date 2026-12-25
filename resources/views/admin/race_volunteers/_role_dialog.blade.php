{{-- Add, edit or remove a role. Buttons call editRole(role), or editRole() for a new one. --}}
@php
$field = 'w-full rounded-lg border border-gray-200 text-sm px-3 py-2 mb-1 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent';
@endphp
<dialog id="role-dialog" aria-labelledby="role-title" onclick="event.target === this && this.close()" class="w-[calc(100%-2rem)] max-w-md rounded-xl shadow-xl backdrop:bg-gray-900/50">
    <form id="role-form" method="POST" class="p-6" data-role-form>
        @csrf
        <input type="hidden" name="_method" value="POST">
        <input type="hidden" name="role_id">
        <h2 id="role-title" class="text-base font-semibold text-gray-900"></h2>
        <p class="text-sm text-gray-600 mt-1 mb-5">Roles are shared by all races. Volunteers see the name and description.</p>

        <label for="role-name" class="block text-xs font-medium text-gray-500 mb-1.5">Name</label>
        <input type="text" id="role-name" name="name" required maxlength="100" class="{{ $field }}">
        @error('name', 'role')<p class="text-sm text-red-600" role="alert" data-role-error>{{ $message }}</p>@enderror

        <label for="role-category" class="block text-xs font-medium text-gray-500 mb-1.5 mt-3">Group</label>
        <select id="role-category" name="category" required class="{{ $field }}">
            @foreach(config('volunteer.role_categories') as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        @error('category', 'role')<p class="text-sm text-red-600" role="alert" data-role-error>{{ $message }}</p>@enderror

        <label for="role-description" class="block text-xs font-medium text-gray-500 mb-1.5 mt-3">What they do</label>
        <textarea id="role-description" name="description" required maxlength="500" rows="4" class="{{ $field }}"></textarea>
        @error('description', 'role')<p class="text-sm text-red-600" role="alert" data-role-error>{{ $message }}</p>@enderror

        <div class="flex items-center justify-end gap-2 mt-5">
            <button type="submit" form="remove-role" id="role-remove" class="mr-auto text-sm font-medium text-red-600 hover:underline"
                data-confirm="" data-confirm-message="It comes off the volunteer page, the application form and every race that isn't over. Past races and applications keep it."
                data-confirm-label="Remove Role" data-confirm-tone="red">Remove role</button>
            <button type="button" onclick="this.closest('dialog').close()" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Cancel</button>
            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">Save Role</button>
        </div>
    </form>
    <form id="remove-role" method="POST" data-role-form>
        @csrf
        @method('DELETE')
    </form>
</dialog>

@push('scripts')
<script>
    (() => {
        const dialog = document.getElementById('role-dialog');
        const form = document.getElementById('role-form');
        const url = @json(route('admin.volunteer-roles.store'));

        window.editRole = (role = {}, keepErrors = false) => {
            const isNew = !role.id;
            form.action = isNew ? url : url + '/' + role.id;
            form.elements._method.value = isNew ? 'POST' : 'PUT';
            form.elements.role_id.value = role.id || '';
            form.elements.name.value = role.name || '';
            form.elements.category.value = role.category || 'course';
            form.elements.description.value = role.description || '';
            document.getElementById('role-title').textContent = isNew ? 'Add a role' : 'Edit role';
            document.getElementById('remove-role').action = form.action;
            const remove = document.getElementById('role-remove');
            remove.classList.toggle('hidden', isNew);
            remove.dataset.confirm = 'Remove ' + (role.savedName || role.name) + '?';
            if (!keepErrors) form.querySelectorAll('[data-role-error]').forEach(el => el.remove());
            dialog.showModal();
        };

        // Saving a role reloads the page, so keep the numbers and days typed so far.
        const key = 'roles-and-days-' + @json($race->id);
        const setup = document.getElementById('setup-form');
        const inputs = () => [...setup.elements].filter(el => el.name && !el.name.startsWith('_'));
        document.querySelectorAll('[data-role-form]').forEach(el => el.addEventListener('submit', () => {
            sessionStorage.setItem(key, JSON.stringify(Object.fromEntries(inputs().map(input => [input.name, input.value]))));
        }));
        const typed = JSON.parse(sessionStorage.getItem(key) || '{}');
        sessionStorage.removeItem(key);
        inputs().forEach(input => { if (input.name in typed) input.value = typed[input.name]; });

        @if($errors->role->any())
        editRole({{ Js::from([
            'id' => old('role_id'), 'name' => old('name'), 'category' => old('category'), 'description' => old('description'),
            'savedName' => $roles->flatten()->firstWhere('id', old('role_id'))?->name,
        ]) }}, true);
        @endif
    })();
</script>
@endpush
