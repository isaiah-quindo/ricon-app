{{-- One person's hours, recorded right in the table. $volunteer, $race, $person --}}
@php
$saved = $volunteer->hours === null ? '' : (string) $volunteer->hours;
$failed = old('hours_for') === $volunteer->id && $errors->has('hours');
$typed = $failed && is_scalar(old('hours')) ? (string) old('hours') : $saved;
$planned = count($volunteer->slotKeys('schedule')) * 6; // each time of day in config/volunteer.php is 6 hours
@endphp
<div x-data="{
        editing: @js($failed), hours: @js($typed), saved: @js($saved), was: @js($volunteer->rewardLabel()),
        open() { this.editing = true; this.$nextTick(() => this.$refs.hours.select()); },
        close() { this.editing = false; this.hours = this.saved; this.$nextTick(() => this.$refs.open.focus()); },
        get earns() {
            if (this.hours === '' || this.hours === null) return this.saved === '' ? '' : 'Clears their hours';
            const hours = Number(this.hours);
            if (this.saved !== '' && hours === Number(this.saved)) return this.was ?? 'No credit';
            if (hours === 0) return `Didn't show up`;
            if (hours >= {{ $race->kit_hours }}) return 'Free race kit';
            return {{ $race->credit_amount > 0 ? 'true' : 'false' }} && hours >= {{ $race->credit_hours }} ? @js(\App\Services\VolunteerCredits::peso($race->credit_amount) . ' credit') : 'No credit';
        },
    }">
    <div x-show="!editing" @if($failed) style="display: none;" @endif>
        @if($volunteer->hours !== null)
        <p class="font-medium text-gray-900">{{ $volunteer->hours }} {{ $volunteer->hours == 1 ? 'hour' : 'hours' }}</p>
        <p class="mt-1 text-xs text-gray-600">{{ $volunteer->rewardLabel() ?? ($volunteer->hours > 0 ? 'No credit' : "Didn't show up") }}</p>
        @endif
        <button type="button" x-ref="open" @click="open()" aria-label="{{ $volunteer->hours === null ? 'Record' : 'Change' }} hours for {{ $person->full_name }}"
            class="{{ $volunteer->hours === null ? '' : 'mt-2' }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 px-3 py-1.5 text-xs font-medium rounded-lg shadow-sm transition-colors whitespace-nowrap">{{ $volunteer->hours === null ? 'Record Hours' : 'Change' }}</button>
    </div>
    <form method="POST" action="{{ route('admin.races.volunteers.hours', [$race, $volunteer]) }}" x-show="editing" @keydown.escape="close()" @unless($failed) style="display: none;" @endunless>
        @csrf
        @method('PATCH')
        <input type="hidden" name="was" value="{{ $saved }}">
        <input type="hidden" name="hours_for" value="{{ $volunteer->id }}">
        <div class="flex items-center gap-2">
            <input type="number" name="hours" x-ref="hours" x-model="hours" value="{{ $typed }}" min="0" max="200" step="0.25" inputmode="decimal" aria-label="Hours {{ $person->full_name }} worked"
                class="w-20 rounded-lg border {{ $failed ? 'border-red-400' : 'border-gray-200' }} text-sm px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
            <button type="submit" class="px-3 py-1.5 border border-indigo-600 bg-indigo-600 text-white hover:bg-indigo-700 text-xs font-medium rounded-lg shadow-sm transition-colors">Save</button>
            <button type="button" @click="close()" class="px-3 py-1.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 text-xs font-medium rounded-lg shadow-sm transition-colors">Cancel</button>
        </div>
        <p x-show="earns" x-text="earns" aria-live="polite" class="mt-1.5 text-xs font-medium text-gray-900"></p>
        @if($planned)<button type="button" x-show="hours === ''" @click="hours = '{{ $planned }}'" class="mt-1.5 text-xs font-medium text-indigo-600 hover:underline">Use planned {{ $planned }}</button>@endif
        @if($failed)<p class="mt-1.5 max-w-56 text-xs text-red-600" role="alert">{{ $errors->first('hours') }}</p>@endif
    </form>
</div>
