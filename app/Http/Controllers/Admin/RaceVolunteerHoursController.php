<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceVolunteerStatus as Status;
use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\RaceVolunteer;
use App\Models\User;
use App\Services\VolunteerCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The hours one volunteer worked at a race, saved from their row in the Volunteers tab. They decide what the person earns. Sends no email. */
class RaceVolunteerHoursController extends Controller
{
    public function __invoke(Request $request, Race $race, RaceVolunteer $raceVolunteer): RedirectResponse
    {
        // Back to the same filters, at this person's row.
        $back = url()->previous(route('admin.races.volunteers.index', $race)) . "#v-{$raceVolunteer->id}";

        if (! $race->canRecordHours()) {
            return redirect()->to($back)->with('error', 'You can record hours from ' . $race->hoursFrom()->format('M j, Y') . ', the first day volunteers are needed.');
        }

        try {
            $volunteer = $this->save($request, $race, $raceVolunteer);
        } catch (ValidationException $e) {
            // Reopens the box in their row, with the message.
            throw $e->redirectTo($back);
        }

        $name = $volunteer->application->full_name;

        return redirect()->to($back)->with('success', match (true) {
            $volunteer->hours === null => "{$name}'s hours were cleared.",
            $volunteer->hours == 0     => "{$name} is marked as not showing up.",
            default                    => "{$name}: {$volunteer->hours} hours, " . ($volunteer->rewardLabel() ?? 'no credit') . '. No email was sent.',
        });
    }

    private function save(Request $request, Race $race, RaceVolunteer $raceVolunteer): RaceVolunteer
    {
        $data = Validator::make($request->all(), [
            'hours' => 'nullable|numeric|min:0|max:200|multiple_of:0.25',
            'was'   => 'nullable|numeric',
        ], ['hours.multiple_of' => 'Use quarter hours, such as 6, 6.25 or 6.5.'])->validate();

        $number = fn (string $key) => filled($data[$key] ?? null) ? (float) $data[$key] : null;
        $hours  = $number('hours');

        return DB::transaction(function () use ($request, $race, $raceVolunteer, $hours, $number) {
            // The same lock a race entry takes before spending, so credit can't be used while it changes.
            User::whereKey($raceVolunteer->application->user_id)->lockForUpdate()->first();
            $row     = RaceVolunteer::with(['application', 'heldUses.registration'])->lockForUpdate()->findOrFail($raceVolunteer->id);
            $reward  = $race->rewardFor($hours);
            $problem = match (true) {
                $hours === $row->hours              => null,
                $row->hours !== $number('was')      => 'Someone else just changed these hours. Check them and try again.',
                $row->status === Status::Withdrawn  => 'They withdrew from this race. Use Add Volunteer if they did help.',
                default                             => $this->alreadyUsed($row, $reward),
            };

            if ($problem) {
                throw ValidationException::withMessages(['hours' => $problem]);
            }

            // Hours that didn't change keep the reward they were saved with.
            if ($hours !== $row->hours) {
                $row->forceFill([
                    'hours'    => $hours,
                    ...$reward,
                    'hours_by' => $hours === null ? null : $request->user()->id,
                    'hours_at' => $hours === null ? null : now(),
                ])->save();
            }

            return $row;
        });
    }

    /** Someone can't lose a reward that already paid for an entry. */
    private function alreadyUsed(RaceVolunteer $row, array $reward): ?string
    {
        $used = $row->heldUses->sum('amount');

        if ($row->heldUses->isEmpty() || ($reward['reward'] === $row->reward && ($row->reward === 'kit' || $reward['reward_amount'] >= $used))) {
            return null;
        }

        $entry = $row->heldUses->first()->registration;
        $what  = $row->reward === 'kit' ? 'free race kit' : VolunteerCredits::peso($used) . ' of this credit';

        return "Their {$what} already paid for {$entry->first_name} {$entry->last_name}'s entry. Reject that entry first.";
    }
}
