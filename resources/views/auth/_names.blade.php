{{-- First and last name, as race forms ask for them. $names (optional): a model to fill them in from. --}}
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 {{ $class ?? '' }}">
    @foreach(['first_name' => ['First Name', 'given-name'], 'last_name' => ['Last Name', 'family-name']] as $field => [$label, $autocomplete])
    <div>
        <x-input-label :for="$field" :value="$label" />
        <x-text-input :id="$field" class="block mt-1 w-full" type="text" :name="$field" :value="old($field, ($names ?? null)?->$field)" required maxlength="100" :autocomplete="$autocomplete" :autofocus="($autofocus ?? false) && $loop->first" />
        <x-input-error :messages="$errors->get($field)" class="mt-2" />
    </div>
    @endforeach
</div>
