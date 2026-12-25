{{-- $status of a registration, $noPayment (optional) when there's nothing to pay --}}
@php
[$label, $colors] = match ($status) {
    'approved' => ['Confirmed', 'bg-green-50 text-green-800'],
    'rejected' => ['Not approved', 'bg-red-50 text-red-800'],
    default    => [($noPayment ?? false) ? 'Checking entry' : 'Checking payment', 'bg-orange-50 text-orange-700'],
};
@endphp
<span class="text-sm font-bold px-3 py-1.5 rounded-full whitespace-nowrap {{ $colors }}">{{ $label }}</span>
