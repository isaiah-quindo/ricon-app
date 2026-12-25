{{-- Approve or decline, then a record of what was decided. --}}
<div class="bg-white rounded-xl border border-gray-200 p-5">
    <div class="flex items-center justify-between gap-2 mb-4">
        <h3 class="text-sm font-semibold text-gray-800">Decision</h3>
        @include('admin.volunteer_applications._status', ['status' => $application->status])
    </div>

    @if($application->isOpen())
    <p class="text-sm text-gray-500 mb-4">Approving makes them a RiCON volunteer. Roles are assigned for each race.</p>
    <form method="POST" action="{{ route('admin.volunteer-applications.approve', $application) }}"
        onsubmit="return confirm('Approve this volunteer? They will be emailed right away.')">
        @csrf
        <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors">Approve and Send Email</button>
    </form>
    <a href="{{ route('admin.volunteer-applications.decline', $application) }}"
        class="block text-center mt-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">Decline…</a>
    @endif

    @if($application->reviewed_at)
    <dl class="space-y-3 text-sm">
        <div>
            <dt class="text-xs text-gray-400">{{ $application->status->name }} by</dt>
            <dd class="text-gray-800">{{ $application->reviewer?->name ?? 'Deleted account' }}, {{ $application->reviewed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</dd>
        </div>
        @if($application->decision_note)
        <div><dt class="text-xs text-gray-400">Personal note</dt><dd class="text-gray-800 whitespace-pre-line break-words">{{ $application->decision_note }}</dd></div>
        @endif
    </dl>
    @endif

    @unless($application->isOpen())
    <form method="POST" action="{{ route('admin.volunteer-applications.resendEmail', $application) }}" class="mt-4 pt-4 border-t border-gray-100"
        onsubmit="return confirm('Send the decision email to this volunteer?')">
        @csrf
        <p class="text-sm mb-2 {{ $application->decision_emailed_at ? 'text-gray-500' : 'text-red-600' }}">
            {{ $application->decision_emailed_at ? 'Emailed ' . $application->decision_emailed_at->timezone('Asia/Manila')->format('M j, Y g:i A') : 'The email has not been sent.' }}
        </p>
        <button type="submit" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">{{ $application->decision_emailed_at ? 'Send Again' : 'Send Email' }}</button>
    </form>
    <form method="POST" action="{{ route('admin.volunteer-applications.reopen', $application) }}" class="mt-4"
        onsubmit="return confirm('Reopen this application so you can decide again?{{ $application->decision_emailed_at ? ' The volunteer was already emailed about the first decision.' : '' }} Reopening sends no email.')">
        @csrf
        <button type="submit" class="text-sm text-gray-600 underline hover:text-gray-900">Reopen application</button>
    </form>
    @endunless
</div>
