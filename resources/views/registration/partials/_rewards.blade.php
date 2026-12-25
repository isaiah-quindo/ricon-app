{{-- Paying with what someone earned by volunteering. $rewards comes from RegistrationController::create(). --}}
@php $kitCategories = $categories->where('free_kit', true)->pluck('name'); @endphp
<fieldset class="bg-white rounded-xl border border-gray-200 p-6">
    <legend class="sr-only">Use your volunteer rewards?</legend>
    <p class="text-sm font-semibold text-gray-900" aria-hidden="true">Use your volunteer rewards?</p>
    <p class="text-sm text-gray-600 mt-0.5 mb-4">You earned these by volunteering. Use them by {{ $rewards['useBy'] }}, for your own entry.</p>
    <input type="hidden" name="credit_shown" :value="creditUsed">
    <div class="flex flex-col gap-2">
        @foreach(array_filter([
            'credit' => $rewards['balance'] > 0 ? ['Use my ' . \App\Services\VolunteerCredits::peso($rewards['balance']) . ' credit', 'It comes off your fee. Anything left stays for next time.'] : null,
            'kit'    => $rewards['kits'] > 0 && $kitCategories->isNotEmpty() ? ['Use my free race kit', 'Pays the whole fee for ' . $kitCategories->join(', ', ' or ') . '.' . ($rewards['kits'] > 1 ? " You have {$rewards['kits']}." : '')] : null,
            ''       => ['Not this time', 'Keep them for another race.'],
        ]) as $value => [$label, $hint])
        <label class="flex items-start gap-3 rounded-lg border p-3.5 cursor-pointer transition-colors" :class="reward === '{{ $value }}' ? 'border-orange-600 bg-orange-50' : 'border-gray-300 hover:border-gray-500'">
            <input type="radio" name="use_reward" value="{{ $value }}" x-model="reward" class="mt-0.5 text-orange-600 focus:ring-orange-500">
            <span class="text-sm">
                <span class="block font-semibold text-gray-900">{{ $label }}</span>
                <span class="block text-gray-600">{{ $hint }}</span>
            </span>
        </label>
        @endforeach
    </div>
    <p x-show="rewardProblem" x-cloak x-text="rewardProblem" role="alert" class="text-sm text-red-600 mt-3"></p>
    @error('use_reward')<p x-show="!rewardProblem" class="text-sm text-red-600 mt-3">{{ $message }}</p>@enderror
</fieldset>
