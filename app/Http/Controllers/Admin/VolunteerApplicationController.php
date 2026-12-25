<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceVolunteerStatus;
use App\Enums\VolunteerApplicationStatus;
use App\Http\Controllers\Controller;
use App\Mail\VolunteerApplicationApproved;
use App\Mail\VolunteerApplicationDeclined;
use App\Models\VolunteerApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class VolunteerApplicationController extends Controller
{
    public function index(Request $request)
    {
        $applications = $this->filtered($request)->with(['preferredRoles', 'reviewer'])
            ->when(true, function ($q) use ($request) {
                $sortable = ['full_name', 'email', 'created_at'];
                $sort = in_array($request->sort, $sortable) ? $request->sort : 'created_at';
                $dir = $request->direction === 'asc' ? 'asc' : 'desc';
                return $q->orderBy($sort, $dir);
            })
            ->paginate(20)
            ->withQueryString();

        return view('admin.volunteer_applications.index', [
            'applications' => $applications,
        ]);
    }

    public function show(VolunteerApplication $volunteerApplication)
    {
        return view('admin.volunteer_applications.show', [
            'application' => $volunteerApplication->load(['preferredRoles', 'reviewer']),
        ]);
    }

    public function approve(Request $request, VolunteerApplication $volunteerApplication): RedirectResponse
    {
        if (! $this->decide($request, $volunteerApplication, VolunteerApplicationStatus::Approved)) {
            return $this->alreadyDecided($volunteerApplication);
        }

        return $this->emailDecision($volunteerApplication, "{$volunteerApplication->full_name} is now a volunteer, {$volunteerApplication->volunteer_code}.");
    }

    /** The decline page: an optional note beside a preview of the email. */
    public function decline(VolunteerApplication $volunteerApplication)
    {
        if (! $volunteerApplication->isOpen()) {
            return $this->alreadyDecided($volunteerApplication);
        }

        $mail = new VolunteerApplicationDeclined($volunteerApplication);

        return view('admin.volunteer_applications.decline', [
            'application' => $volunteerApplication,
            'subject'     => $mail->envelope()->subject,
            'preview'     => $mail->render(),
        ]);
    }

    public function previewDecline(Request $request, VolunteerApplication $volunteerApplication)
    {
        // Set on the model for this preview only. Nothing is saved.
        $volunteerApplication->decision_note = $this->declineNote($request);

        return response((new VolunteerApplicationDeclined($volunteerApplication))->render());
    }

    public function sendDecline(Request $request, VolunteerApplication $volunteerApplication): RedirectResponse
    {
        $note = $this->declineNote($request);

        if (! $this->decide($request, $volunteerApplication, VolunteerApplicationStatus::Declined, ['decision_note' => $note])) {
            return $this->alreadyDecided($volunteerApplication);
        }

        return $this->emailDecision($volunteerApplication, "{$volunteerApplication->full_name}'s application is declined.");
    }

    /** Volunteers can't change this themselves, because shirts are ordered early. */
    public function updateShirtSize(Request $request, VolunteerApplication $volunteerApplication): RedirectResponse
    {
        $volunteerApplication->update($request->validate(['shirt_size' => ['required', Rule::in(config('volunteer.options.shirt_size'))]]));

        return back()->with('success', "{$volunteerApplication->full_name}'s shirt size is now {$volunteerApplication->shirt_size}.");
    }

    public function resendEmail(VolunteerApplication $volunteerApplication): RedirectResponse
    {
        abort_if($volunteerApplication->isOpen(), 404);

        return $this->emailDecision($volunteerApplication);
    }

    /** Undoes a decision, so it can be made again. Sends no email. */
    public function reopen(VolunteerApplication $volunteerApplication): RedirectResponse
    {
        $error = DB::transaction(function () use ($volunteerApplication) {
            // Applying locks the same account, so a new application can't slip in while this one reopens.
            $volunteerApplication->user()->lockForUpdate()->first();
            $current = VolunteerApplication::lockForUpdate()->findOrFail($volunteerApplication->id);

            if ($current->isOpen()) {
                return 'Nothing changed. This application is already open.';
            }

            if ($current->user_id && VolunteerApplication::current()->where('user_id', $current->user_id)->whereKeyNot($current->id)->exists()) {
                return 'This volunteer has applied again since. Review their newer application instead.';
            }

            $assigned = $current->raceVolunteers()->where('status', RaceVolunteerStatus::Assigned)->whereHas('race', fn ($q) => $q->needingVolunteers())->with('race')->first();
            if ($assigned) {
                return "{$current->full_name} has a role at {$assigned->race->name}. Move them to the waitlist there first.";
            }

            $current->forceFill([
                'status'              => VolunteerApplicationStatus::Received,
                'reviewed_by'         => null,
                'reviewed_at'         => null,
                'decision_note'       => null,
                'decision_emailed_at' => null,
            ])->save();

            return null;
        });

        return redirect()->route('admin.volunteer-applications.show', $volunteerApplication)->with(
            $error ? 'error' : 'success',
            $error ?? "{$volunteerApplication->full_name}'s application is open again. No email was sent."
        );
    }

    /** Records a decision. Returns false if it was already made, by a double click or another admin. */
    private function decide(Request $request, VolunteerApplication $application, VolunteerApplicationStatus $status, array $extra = []): bool
    {
        return DB::transaction(function () use ($request, $application, $status, $extra) {
            $current = VolunteerApplication::lockForUpdate()->findOrFail($application->id);

            if (! $current->isOpen()) {
                return false;
            }

            if ($status === VolunteerApplicationStatus::Approved) {
                $current->assignVolunteerNumber();
            }

            $current->forceFill($extra + [
                'status'      => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();

            $application->refresh();

            return true;
        });
    }

    /** The decision is already saved here, so a mail outage only means sending again later. */
    private function emailDecision(VolunteerApplication $application, string $message = ''): RedirectResponse
    {
        $sent = rescue(function () use ($application) {
            Mail::to($application->email)->send($application->status === VolunteerApplicationStatus::Approved
                ? new VolunteerApplicationApproved($application)
                : new VolunteerApplicationDeclined($application));

            $application->forceFill(['decision_emailed_at' => now()])->save();

            return true;
        }, false);

        return redirect()->route('admin.volunteer-applications.show', $application)->with(
            $sent ? 'success' : 'error',
            trim($message . ($sent ? " Email sent to {$application->email}." : ' The email could not be sent. Try sending it again from this page.'))
        );
    }

    private function alreadyDecided(VolunteerApplication $application): RedirectResponse
    {
        $status = strtolower($application->fresh()->status->name);

        return redirect()->route('admin.volunteer-applications.show', $application)
            ->with('error', "Nothing changed. This application is already {$status}.");
    }

    private function declineNote(Request $request): ?string
    {
        return $request->validate(['decision_note' => ['nullable', 'string', 'max:1000']])['decision_note'] ?? null;
    }

    /** Approved people live on the Volunteers page, so they only show here with "Show approved" on. */
    private function filtered(Request $request)
    {
        $statuses = $request->status === VolunteerApplicationStatus::Received->value || $request->status === VolunteerApplicationStatus::Declined->value
            ? [$request->status]
            : [VolunteerApplicationStatus::Received, VolunteerApplicationStatus::Declined];

        if ($request->boolean('approved')) {
            $statuses[] = VolunteerApplicationStatus::Approved;
        }

        return VolunteerApplication::whereIn('status', $statuses)
            ->when($request->search, fn($q) => $q->search($request->search));
    }

    public function export(Request $request)
    {
        $applications = $this->filtered($request)->with(['preferredRoles', 'reviewer'])
            ->latest()
            ->get();

        $filename = 'volunteer-applications-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($applications) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'id', 'full_name', 'email', 'mobile_number', 'city_province',
                'shirt_size', 'preferred_hours', 'available_dates',
                'running_experience', 'years_running', 'longest_trail_run', 'longest_distance',
                'previous_event_experience', 'previous_volunteer_roles', 'previous_roles_other',
                'skills_certifications', 'physical_readiness',
                'preferred_roles',
                'consent_shift', 'consent_benefits', 'consent_alt_role',
                'motivation', 'contribution', 'heard_from', 'placement_notes', 'status', 'reviewed_by', 'reviewed_at', 'submitted_at',
            ]);

            foreach ($applications as $application) {
                fputcsv($handle, [
                    $application->id,
                    $application->full_name,
                    $application->email,
                    $application->mobile_number,
                    $application->city_province,
                    $application->shirt_size,
                    $application->preferred_hours,
                    implode('; ', $application->available_dates ?? []),
                    implode('; ', $application->running_experience ?? []),
                    $application->years_running,
                    $application->longest_trail_run,
                    $application->longest_distance,
                    implode('; ', $application->previous_event_experience ?? []),
                    implode('; ', $application->previous_volunteer_roles ?? []),
                    $application->previous_roles_other,
                    implode('; ', $application->skills_certifications ?? []),
                    implode('; ', $application->physical_readiness ?? []),
                    implode('; ', $application->roleNames()),
                    $application->consent_shift ? 'yes' : 'no',
                    $application->consent_benefits ? 'yes' : 'no',
                    $application->consent_alt_role ? 'yes' : 'no',
                    $application->motivation,
                    $application->contribution,
                    $application->heard_from,
                    $application->placement_notes,
                    $application->status->value,
                    $application->reviewer?->name,
                    $application->reviewed_at?->toDateTimeString(),
                    $application->created_at->toDateTimeString(),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
