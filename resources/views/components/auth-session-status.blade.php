@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'rounded-xl bg-green-50 border border-green-200 text-green-800 font-semibold p-4']) }}>
        {{ $status }}
    </div>
@endif
