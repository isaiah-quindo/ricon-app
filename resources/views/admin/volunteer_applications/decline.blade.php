@extends('layouts.admin')
@section('title', 'Decline Volunteer Application')

@section('content')
<div class="mb-6">
    <a href="{{ route('admin.volunteer-applications.show', $application) }}" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 transition-colors">
        <x-heroicon-o-chevron-left class="stroke-2 w-4 h-4" />
        Back to {{ $application->full_name }}
    </a>
</div>

<script>
function declinePreview() {
    return {
        note: @json(old('decision_note', '')),
        html: @json($preview),
        failed: false,
        async refresh() {
            try {
                const res = await fetch(@json(route('admin.volunteer-applications.previewDecline', $application)), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                    body: JSON.stringify({ decision_note: this.note }),
                });
                this.failed = !res.ok;
                if (res.ok) this.html = await res.text();
            } catch (e) { this.failed = true; }
        },
    };
}
</script>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start" x-data="declinePreview()">
    <form method="POST" action="{{ route('admin.volunteer-applications.sendDecline', $application) }}" class="bg-white rounded-xl border border-gray-200 p-5">
        @csrf
        <h2 class="text-lg font-bold text-gray-900 mb-1">Decline {{ $application->full_name }}</h2>
        <p class="text-sm text-gray-500 mb-5 break-words">This email goes to {{ $application->email }}.</p>

        <label for="decision_note" class="block text-sm font-medium text-gray-700 mb-1.5">Personal note (optional)</label>
        <textarea id="decision_note" name="decision_note" rows="6" maxlength="1000" x-model="note" @input.debounce.500ms="refresh()"
            class="w-full rounded-lg border border-gray-300 text-sm text-gray-700 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
        <p class="text-xs text-gray-500 mt-1">The volunteer will read this.</p>
        @error('decision_note')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror

        <button type="submit" class="w-full mt-5 px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 transition-colors">Decline and Send Email</button>
    </form>

    <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 text-sm">
            <span class="text-gray-400">Subject:</span> <span class="font-medium text-gray-800">{{ $subject }}</span>
            <p x-show="failed" x-cloak class="text-red-600 mt-1">The preview could not update. Refresh the page and try again.</p>
        </div>
        <iframe title="Email preview" sandbox="" :srcdoc="html" class="w-full h-[680px]"></iframe>
    </div>
</div>
@endsection
