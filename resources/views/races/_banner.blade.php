{{-- A race's logo on the generic dark background. Race logos are made for dark backgrounds. $race, $class (height) --}}
<div class="relative flex items-center justify-center p-8 bg-gradient-to-br from-[#274B35] to-[#0d1a13] {{ $class }}">
    <div class="absolute inset-0 opacity-20" style="background-image:url('/images/pattern-1.svg'); background-size:auto 95px;"></div>
    <img src="{{ $race->logo_url ?? '/ricon-logo.svg' }}" alt="" class="relative max-w-[16rem] max-h-full object-contain">
</div>
