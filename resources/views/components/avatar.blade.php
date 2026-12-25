@props(['user' => null, 'name' => null])
{{-- Someone's photo over their initials, so the initials show if there's no photo or it can't load.
     $name is for people without an account. Set the size with classes. --}}
<span aria-hidden="true" {{ $attributes->class('relative flex-none inline-flex items-center justify-center rounded-full overflow-hidden text-white font-bold') }}
    style="background-color: {{ $user?->avatarColor() ?? '#475569' }}">{{ ($user ?? new \App\Models\User(['name' => $name]))->initials() }}@if($user?->avatarUrl())<img src="{{ $user->avatarUrl() }}" alt="" onerror="this.remove()" class="absolute inset-0 w-full h-full object-cover">@endif</span>
