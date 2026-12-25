<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RaceVolunteerStatus as Status;
use App\Http\Controllers\Controller;
use App\Models\Race;
use App\Models\RaceVolunteer;
use App\Models\Registration;
use App\Models\VolunteerApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A race's Volunteers tab: who applied to help, and what they'll do. Nothing here sends email. */
class RaceVolunteerController extends Controller
{
    public function index(Request $request, Race $race)
    {
        $volunteers = $this->filtered($request, $race)->paginate(50)->withQueryString();

        return view('admin.race_volunteers.index', [
            'race'       => $race,
            'volunteers' => $volunteers,
            'total'      => $race->raceVolunteers()->count(),
            'roles'      => $race->volunteerRoles,
            'assigned'   => $this->assignedCounts($race),
            'slotCounts' => $this->slotCounts($race),
            'running'    => $this->running($race, $volunteers->pluck('application.email')),
            'toEmail'    => $race->raceVolunteers()->toEmail()->count(),
            'toReward'   => $race->raceVolunteers()->toEmailReward()->count(),
            'hoursMissing' => $race->raceVolunteers()->active()->whereNull('hours')->count(),
            'toInvite'   => VolunteerApplication::toInvite($race)->count(),
            'addable'    => VolunteerApplication::approved()
                ->whereDoesntHave('raceVolunteers', fn ($q) => $q->active()->where('race_id', $race->id))
                ->orderBy('full_name')->get(['id', 'full_name', 'email']),
        ]);
    }

    /** Adds someone who asked another way, or who has no account. */
    public function store(Request $request, Race $race): RedirectResponse
    {
        $data = $request->validate([
            'volunteer' => ['required', 'uuid', Rule::exists('volunteer_applications', 'id')->where('status', 'approved')],
        ], ['volunteer.required' => 'Choose a volunteer to add.']);

        $volunteer = DB::transaction(function () use ($race, $data) {
            VolunteerApplication::lockForUpdate()->findOrFail($data['volunteer']);
            $volunteer = $race->raceVolunteers()->firstOrNew(['volunteer_application_id' => $data['volunteer']]);

            if ($volunteer->exists && $volunteer->status !== Status::Withdrawn) {
                throw ValidationException::withMessages(['volunteer' => 'They are already on the list.']);
            }

            $volunteer->startOver([]);

            return $volunteer;
        });

        return redirect()->route('admin.races.volunteers.index', $race)
            ->with('assign', $volunteer->id) // opens the Assign window
            ->with('success', "{$volunteer->application->full_name} is on the list. No email was sent.");
    }

    /** Gives someone a role and the times they'll work, puts them on the waitlist, or takes their role away. */
    public function update(Request $request, Race $race, RaceVolunteer $raceVolunteer): RedirectResponse
    {
        $hasRole = $request->filled('role') && $request->role !== 'waitlist';
        $data    = $request->validate([
            'role'         => ['nullable', 'string', $request->role === 'waitlist' ? 'in:waitlist' : $this->roleOf($race)],
            'schedule'     => [Rule::requiredIf($hasRole), 'array:' . $race->volunteerDays()->map->toDateString()->implode(',')],
            'schedule.*'   => 'array',
            'schedule.*.*' => [Rule::in(array_keys(config('volunteer.times')))],
        ], [
            'schedule.required' => 'Choose at least one time they\'ll work.',
            'schedule.array'    => 'The days for this race changed. Choose the times again.',
        ]);
        $role     = $data['role'] ?? null;
        $schedule = $hasRole ? $race->volunteerSlots($data['schedule']) : null;

        if ($hasRole && ! $schedule) {
            throw ValidationException::withMessages(['schedule' => 'Choose at least one time they\'ll work.']);
        }

        $error = DB::transaction(function () use ($raceVolunteer, $role, $schedule) {
            $volunteer = RaceVolunteer::lockForUpdate()->findOrFail($raceVolunteer->id);

            return match (true) {
                $volunteer->status === Status::Withdrawn => 'They have withdrawn, so nothing changed. Use Add Volunteer if they are back.',
                ! $volunteer->application()->approved()->exists() => 'They are no longer an approved volunteer, so nothing changed.',
                // They were told something, so they have to be told something new.
                ! $role && $volunteer->emailed_at !== null => 'They already got an email about this race. Choose another role or the waitlist.',
                default => $volunteer->update([
                    'status'            => match ($role) { null => Status::Offered, 'waitlist' => Status::Waitlisted, default => Status::Assigned },
                    'volunteer_role_id' => $role === 'waitlist' ? null : $role,
                    'schedule'          => $schedule,
                ]) ? null : 'Nothing was saved. Try again.',
            };
        });

        // Back to the same filters, at this person's row.
        $back = redirect()->to(url()->previous(route('admin.races.volunteers.index', $race)) . "#v-{$raceVolunteer->id}");

        return $error ? $back->with('error', $error) : $back->with('success', $this->savedMessage($race, $raceVolunteer->fresh(['application', 'role'])));
    }

    public function export(Request $request, Race $race)
    {
        $volunteers = $this->filtered($request, $race)->get();
        $running    = $this->running($race, $volunteers->pluck('application.email'));

        return response()->streamDownload(function () use ($volunteers, $running) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['volunteer_id', 'full_name', 'mobile_number', 'email', 'shirt_size', 'status', 'role', 'assigned_times', 'preferred_roles', 'can_help', 'note', 'also_running', 'told_by_email']);

            foreach ($volunteers as $volunteer) {
                $person = $volunteer->application;
                fputcsv($handle, [
                    $person->volunteer_code,
                    $person->full_name,
                    $person->mobile_number,
                    $person->email,
                    $person->shirt_size,
                    $volunteer->status->label(),
                    $volunteer->role?->name,
                    implode('; ', $volunteer->scheduleLines()),
                    $volunteer->preferredRoles->pluck('name')->implode('; '),
                    implode('; ', $volunteer->availabilityLines()),
                    $volunteer->note,
                    $running[strtolower($person->email)] ?? '',
                    $volunteer->emailed_at && ! $volunteer->needsEmail() ? 'yes' : 'no',
                ]);
            }

            fclose($handle);
        }, "volunteers-{$race->slug}-" . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    // Shared by index() and export() so the CSV matches the screen.
    private function filtered(Request $request, Race $race): Builder
    {
        $filter = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;
        $status = Status::tryFrom($filter('status') ?? '');
        $role   = $race->volunteerRoles->firstWhere('id', $filter('role'));
        $day    = $race->volunteerDays()->first(fn ($day) => $day->toDateString() === $filter('day'));
        $works  = $race->volunteerDays()->first(fn ($day) => $day->toDateString() === $filter('works'));

        return RaceVolunteer::where('race_id', $race->id)
            ->with(['application', 'role', 'preferredRoles'])
            ->when($filter('search'), fn ($q, $term) => $q->whereHas('application', fn ($q) => $q->search($term)))
            ->when($status, fn ($q) => $q->where('status', $status))
            // Assigned to it, or would like it.
            ->when($role, fn ($q) => $q->where(fn ($q) => $q->where('volunteer_role_id', $role->id)
                ->orWhereHas('preferredRoles', fn ($q) => $q->whereKey($role->id))))
            ->when($day, fn ($q) => $q->whereJsonContainsKey('availability->' . $day->toDateString()))
            ->when($works, fn ($q) => $q->where('status', Status::Assigned)->where('schedule', 'like', '%"' . $works->toDateString() . '"%'))
            ->orderByRaw("case status when 'offered' then 0 when 'withdrawn' then 2 else 1 end")
            ->orderBy('created_at')
            ->orderBy('id');
    }

    private function roleOf(Race $race): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('race_volunteer_roles', 'volunteer_role_id')->where('race_id', $race->id);
    }

    /** @return Collection<string, int> role id => people assigned */
    private function assignedCounts(Race $race): Collection
    {
        return $race->raceVolunteers()->where('status', Status::Assigned)->groupBy('volunteer_role_id')
            ->selectRaw('volunteer_role_id, count(*) as people')->pluck('people', 'volunteer_role_id');
    }

    /** @return array<string, array<string, int>> role id => "2027-11-12 morning" => people working then */
    private function slotCounts(Race $race): array
    {
        $counts = [];

        foreach ($race->raceVolunteers()->where('status', Status::Assigned)->get(['volunteer_role_id', 'schedule']) as $volunteer) {
            foreach ($volunteer->slotKeys('schedule') as $slot) {
                $counts[$volunteer->volunteer_role_id][$slot] = ($counts[$volunteer->volunteer_role_id][$slot] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /** @return array<string, string> email => the category they're running in this race */
    private function running(Race $race, Collection $emails): array
    {
        return Registration::forRace($race)->where('status', '!=', 'rejected')->with('raceCategory')
            ->whereIn(DB::raw('lower(email)'), $emails->map(fn ($email) => strtolower($email))->all())
            ->get()->mapWithKeys(fn ($runner) => [strtolower($runner->email) => $runner->raceCategory->name])->all();
    }

    private function savedMessage(Race $race, RaceVolunteer $volunteer): string
    {
        $name = $volunteer->application->full_name;

        if ($volunteer->status !== Status::Assigned) {
            return $volunteer->status === Status::Waitlisted ? "{$name} is on the waitlist." : "{$name} has no role yet.";
        }

        $needed = $race->volunteerRoles->firstWhere('id', $volunteer->volunteer_role_id)->pivot->needed;
        $people = $this->assignedCounts($race)[$volunteer->volunteer_role_id];

        return "{$name}: {$volunteer->role->name}." . ($people > $needed ? " That role now has {$people} people, but needs only {$needed}." : '');
    }
}
