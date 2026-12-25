{{-- Preview and send one of a race's volunteer emails. See RaceVolunteerEmailController. --}}
@extends('layouts.admin')
@section('title', $heading)

@section('content')
@php
$perClick = \App\Http\Controllers\Admin\RaceVolunteerEmailController::PER_CLICK;
$now = min($count, $perClick);
@endphp

<a href="{{ route('admin.races.volunteers.index', $race) }}" class="inline-flex items-center gap-1.5 mb-6 text-sm text-gray-500 hover:text-gray-700 transition-colors">
    <x-heroicon-o-chevron-left class="stroke-2 w-4 h-4" /> Back to {{ $race->name }} volunteers
</a>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h1 class="text-lg font-bold text-gray-900 mb-1">{{ $heading }}</h1>
        <p class="text-sm text-gray-600 mb-4">{{ $intro }}</p>

        @if($blocked)
        <p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3.5 py-2.5">{{ $blocked }}</p>
        @elseif(! $count)
        <p class="text-sm text-gray-900 font-medium">There's nobody to email right now.</p>
        @else
        <p class="text-sm font-medium text-gray-900 mb-2">{{ $count === 1 ? '1 person' : "{$count} people" }} will get this{{ $count > $perClick ? ", {$perClick} at a time" : '' }}:</p>
        <p class="text-sm text-gray-600 -mt-1 mb-2">Click a name to preview their email.</p>
        <div class="max-h-80 overflow-y-auto border border-gray-200 rounded-lg mb-5">
            <table class="w-full text-sm text-left">
                <thead class="sticky top-0 bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <tr><th class="px-3 py-2">Name</th><th class="px-3 py-2">{{ $column }}</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($people as [$id, $name, $detail])
                    <tr class="align-top has-[[aria-current]]:bg-indigo-50">
                        <td class="px-3 py-2 font-medium"><a href="{{ request()->fullUrlWithQuery(['person' => $id]) }}" data-person @if($id === $shown) aria-current="true" @endif
                            title="Preview this email" class="text-gray-900 hover:text-indigo-600 hover:underline aria-[current]:text-indigo-700">{{ $name }}</a></td>
                        <td class="px-3 py-2 text-gray-600 [overflow-wrap:anywhere]">{{ $detail }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ $action }}" onsubmit="this.querySelector('button').disabled = true">
            @csrf
            <button type="submit" class="w-full px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 disabled:opacity-50 transition-colors">Send {{ $now }} {{ Str::plural('Email', $now) }}</button>
        </form>
        @endif

        @if($noAccount)
        <p class="text-sm text-gray-600 mt-5 pt-4 border-t border-gray-100">{{ $noAccount === 1 ? '1 approved volunteer has' : "{$noAccount} approved volunteers have" }} no account, so they can't apply online and won't get this. You can add them yourself with Add Volunteer.</p>
        @endif
    </div>

    @if($preview)
    <div id="preview" class="lg:col-span-2 bg-white rounded-xl border border-gray-200 overflow-hidden scroll-mt-20" aria-live="polite">
        <div class="px-5 py-3 border-b border-gray-100 text-sm space-y-1">
            @if($to)<p class="break-words"><span class="text-gray-500">To:</span> <span class="font-medium text-gray-800">{{ $to }}</span></p>@endif
            <p><span class="text-gray-500">Subject:</span> <span class="font-medium text-gray-800">{{ $subject }}</span></p>
        </div>
        <iframe title="Email preview" sandbox="" srcdoc="{{ $preview }}" class="w-full h-[680px]"></iframe>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Swaps only the preview, so the list keeps its place. Without this, the links reload the page.
    let latest = 0;
    document.addEventListener('click', async (event) => {
        const link = event.target.closest('[data-person]');
        if (! link || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const mine = ++latest;
        try {
            const res = await fetch(link.href);
            if (! res.ok || res.redirected) throw new Error();
            const page = new DOMParser().parseFromString(await res.text(), 'text/html');
            if (mine !== latest) return;
            // They may have withdrawn or been emailed since. Reload to get the new list.
            if (page.querySelector('[data-person][aria-current]')?.href !== link.href) throw new Error();
            const preview = document.getElementById('preview');
            preview.replaceChildren(...page.getElementById('preview').children);
            document.querySelectorAll('[data-person]').forEach((el) => el.toggleAttribute('aria-current', el === link));
            history.replaceState(null, '', link.href);
            if (matchMedia('(max-width: 1023px)').matches) preview.scrollIntoView({ behavior: 'smooth' });
        } catch (e) {
            if (mine === latest) location = link.href;
        }
    });
</script>
@endpush
