@extends('layouts.public')
@section('title', 'Races')
@section('og_title', 'Races | RiCON')

@section('content')
<section class="bg-[#0d0d0d] pt-36 text-center">
    <div class="mx-auto px-8" style="max-width:1280px;">
        <h1 class="text-4xl md:text-5xl font-black text-white">Races</h1>
    </div>
</section>
@include('races._lists')
@endsection
