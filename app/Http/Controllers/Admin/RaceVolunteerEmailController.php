<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\RaceVolunteerPlaced;
use App\Mail\RaceVolunteersNeeded;
use App\Models\Race;
use App\Models\RaceVolunteer;
use App\Models\VolunteerApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The two emails a race sends its volunteers. Both are previewed first and only sent by a click.
 * Each person is marked before their email goes out, so a double click can't send it twice.
 */
class RaceVolunteerEmailController extends Controller
{
    // Emails are sent while the admin waits, so one click sends a limited number.
    public const PER_CLICK = 50;

    public function invite(Race $race)
    {
        $waiting = VolunteerApplication::toInvite($race);
        $mail    = new RaceVolunteersNeeded($race, $waiting->clone()->first() ?? new VolunteerApplication(['full_name' => 'Ana Reyes']));

        return view('admin.race_volunteers.email', [
            'race'      => $race,
            'heading'   => 'Email volunteers about this race',
            'intro'     => "Tells approved volunteers they can offer to help. It skips anyone who already offered or already got this email.",
            'count'     => $waiting->count(),
            'column'    => 'Email',
            'people'    => $waiting->clone()->limit(self::PER_CLICK)->get()->map(fn ($person) => [$person->full_name, $person->email]),
            'noAccount' => VolunteerApplication::approved()->whereNull('user_id')->count(),
            'action'    => route('admin.races.volunteers.invite.send', $race),
            'blocked'   => $race->isVolunteeringOpen() ? null : 'Open volunteering first, so people can offer when they get the email.',
            'subject'   => $mail->envelope()->subject,
            'preview'   => $mail->render(),
        ]);
    }

    public function sendInvites(Race $race): RedirectResponse
    {
        if (! $race->isVolunteeringOpen()) {
            return back()->with('error', 'Open volunteering first. No emails were sent.');
        }

        $row = fn ($person) => ['race_id' => $race->id, 'volunteer_application_id' => $person->id];

        return $this->sendAll(
            $race,
            VolunteerApplication::toInvite($race)->limit(self::PER_CLICK)->get(),
            function ($person) use ($race, $row) {
                if (! DB::table('race_volunteer_invites')->insertOrIgnore([...$row($person), 'sent_at' => now()])) {
                    return null;
                }

                return [
                    fn () => Mail::to($person->email)->send(new RaceVolunteersNeeded($race, $person)),
                    fn () => DB::table('race_volunteer_invites')->where($row($person))->delete(),
                ];
            },
            fn () => VolunteerApplication::toInvite($race)->count(),
        );
    }

    public function assignments(Race $race)
    {
        $waiting = $race->raceVolunteers()->toEmail()->with(['application', 'role', 'race']);
        $first   = $waiting->clone()->orderBy('created_at')->first();
        $mail    = $first ? new RaceVolunteerPlaced($first, $first->emailed_at !== null) : null;

        return view('admin.race_volunteers.email', [
            'race'      => $race,
            'heading'   => 'Send assignments',
            'intro'     => 'Tells people their role, or that they are on the waitlist. It only goes to people who have not been told, or whose role changed.',
            'count'     => $waiting->count(),
            'column'    => 'Role',
            'people'    => $waiting->clone()->orderBy('created_at')->limit(self::PER_CLICK)->get()->map(fn ($v) => [$v->application->full_name, $v->role?->name ?? 'Waitlist']),
            'noAccount' => 0,
            'action'    => route('admin.races.volunteers.assignments.send', $race),
            'blocked'   => null,
            'subject'   => $mail?->envelope()->subject,
            'preview'   => $mail?->render(),
        ]);
    }

    public function sendAssignments(Race $race): RedirectResponse
    {
        return $this->sendAll(
            $race,
            $race->raceVolunteers()->toEmail()->orderBy('created_at')->limit(self::PER_CLICK)->get(),
            fn ($row) => DB::transaction(function () use ($row) {
                $volunteer = RaceVolunteer::with(['application', 'role', 'race'])->lockForUpdate()->find($row->id);

                // Someone may have withdrawn or been moved since the list was read.
                if (! $volunteer?->needsEmail()) {
                    return null;
                }

                $before = $volunteer->only(['emailed_status', 'emailed_role_id', 'emailed_at']);
                $volunteer->forceFill(['emailed_status' => $volunteer->status, 'emailed_role_id' => $volunteer->volunteer_role_id, 'emailed_at' => now()])->save();

                return [
                    fn () => Mail::to($volunteer->application->email)->send(new RaceVolunteerPlaced($volunteer, $before['emailed_at'] !== null)),
                    fn () => $volunteer->forceFill($before)->save(),
                ];
            }),
            fn () => $race->raceVolunteers()->toEmail()->count(),
        );
    }

    /** @param  callable  $claim  marks one person, then returns [send it, undo the mark], or null to skip them */
    private function sendAll(Race $race, iterable $people, callable $claim, callable $left): RedirectResponse
    {
        $sent = $failed = 0;

        foreach ($people as $person) {
            if (! $job = $claim($person)) {
                continue;
            }

            [$send, $undo] = $job;
            rescue(function () use ($send) { $send(); return true; }, false) ? $sent++ : [$undo(), $failed++];
        }

        $left    = $left();
        $message = $sent === 1 ? 'Sent 1 email.' : "Sent {$sent} emails.";
        $message .= $failed ? " {$failed} could not be sent." : '';
        $message .= $left ? " {$left} still to send. Open this page again to send more." : '';

        return redirect()->route('admin.races.volunteers.index', $race)->with($failed ? 'error' : 'success', $message);
    }
}
