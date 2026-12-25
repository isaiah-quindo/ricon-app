{{-- $race. Open can still be waiting for its start date or past its end date. --}}
@php
[$label, $colors] = match (true) {
    $race->isRegistrationOpen()                          => ['Open', 'text-green-700 bg-green-50 border-green-200'],
    $race->opensLater()                                  => ['Opens ' . $race->registration_opens_at->timezone(\App\Models\Race::TIMEZONE)->format('M j, g:i A'), 'text-amber-800 bg-amber-50 border-amber-200'],
    $race->status === \App\Enums\RaceStatus::Draft       => ['Draft', 'text-gray-600 bg-gray-100 border-gray-200'],
    default                                              => ['Closed', 'text-gray-600 bg-gray-100 border-gray-200'],
};
@endphp
<span class="inline-flex items-center text-xs font-medium border rounded-full px-2.5 py-1 {{ $colors }}">{{ $label }}</span>
