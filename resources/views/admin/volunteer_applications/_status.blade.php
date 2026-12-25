@php
$colors = match ($status) {
    \App\Enums\VolunteerApplicationStatus::Received => 'bg-yellow-50 border-yellow-200 text-yellow-800',
    \App\Enums\VolunteerApplicationStatus::Approved => 'bg-green-50 border-green-200 text-green-700',
    \App\Enums\VolunteerApplicationStatus::Declined => 'bg-gray-100 border-gray-200 text-gray-600',
};
@endphp
<span class="inline-flex items-center px-2 py-1 border text-xs font-medium rounded-md {{ $colors }}">{{ $status->name }}</span>
