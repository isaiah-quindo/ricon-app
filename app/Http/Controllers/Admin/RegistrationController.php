<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationApproved;
use App\Mail\RegistrationRejected;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\PaymentProof;
use App\Models\User;
use App\Services\GroupSummaryNotifier;
use App\Services\VolunteerCredits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    private const SHIRT_SIZES = Registration::SHIRT_SIZES;

    // Registrations for one race (inside its page), or any race when none is in the address
    public function index(Request $request, ?Race $race = null)
    {
        $inRace = $race !== null;
        $race ??= $this->selectedRace($request);

        $registrations = Registration::with(['raceCategory.race', 'paymentProof', 'group'])
            ->tap(fn($q) => $this->applyFilters($q, $request, $race))
            ->when(true, function ($q) use ($request) {
                $sortable = ['last_name', 'status', 'bib_number', 'created_at'];
                $sort = in_array($request->sort, $sortable) ? $request->sort : 'created_at';
                $dir = $request->direction === 'asc' ? 'asc' : 'desc';
                return $q->orderBy($sort, $dir);
            })
            ->paginate(20);

        return view('admin.registrations.index', [
            'registrations' => $registrations,
            'race'          => $race,
            'inRace'        => $inRace,
            'races'         => Race::orderByDesc('starts_on')->get(),
            'categories'    => RaceCategory::with('race')
                ->when($race, fn($q) => $q->where('race_id', $race->id))
                ->orderBy('name')
                ->get(),
        ]);
    }

    // A link to one group or category works whichever race it belongs to.
    private function selectedRace(Request $request): ?Race
    {
        $isDirectLink = $request->filled('category') || ($request->filled('group') && $request->group !== 'any');

        return $isDirectLink && ! $request->filled('race') ? null : Race::selected($request);
    }

    // Shared by index() and export() so the CSV always matches what is on screen.
    private function applyFilters(Builder $query, Request $request, ?Race $race): Builder
    {
        return $query
            ->forRace($race)
            ->when(is_string($request->query('search')) ? $request->query('search') : null, fn($q, $term) => $q->search($term))
            ->when($request->category,   fn($q) => $q->where('race_category_id', $request->category))
            ->when($request->status,     fn($q) => $q->where('status', $request->status))
            ->when($request->shirt_size, fn($q) => $q->where('shirt_size', $request->shirt_size))
            ->when($request->sex,        fn($q) => $q->where('sex', $request->sex))
            ->when($request->group, function ($q) use ($request) {
                // Either a specific group's reference code, or every grouped registration.
                return $request->group === 'any'
                    ? $q->whereHas('group', fn($g) => $g->groups())
                    : $q->whereHas('group', fn($g) => $g->where('reference_code', $request->group));
            })
            ->when($request->age_group, function ($q) use ($request) {
                $now = now();
                return match ($request->age_group) {
                    'under20' => $q->where('birthdate', '>', $now->copy()->subYears(20)),
                    '20-29'   => $q->whereBetween('birthdate', [$now->copy()->subYears(30), $now->copy()->subYears(20)]),
                    '30-39'   => $q->whereBetween('birthdate', [$now->copy()->subYears(40), $now->copy()->subYears(30)]),
                    '40-49'   => $q->whereBetween('birthdate', [$now->copy()->subYears(50), $now->copy()->subYears(40)]),
                    '50plus'  => $q->where('birthdate', '<', $now->copy()->subYears(50)),
                    default   => $q,
                };
            });
    }

    // Export filtered registrations to CSV
    public function export(Request $request)
    {
        $race = $this->selectedRace($request);

        $registrations = Registration::with(['raceCategory.race', 'discountCode', 'group', 'creditUses'])
            ->tap(fn($q) => $this->applyFilters($q, $request, $race))
            ->latest()
            ->get();

        $filename = 'registrations-' . ($race ? $race->slug . '-' : '') . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($registrations) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'id', 'group_reference', 'group_size', 'race', 'race_category', 'first_name', 'last_name', 'sex',
                'email', 'mobile_number', 'birthdate', 'address', 'nationality', 'affiliation', 'shirt_size',
                'emergency_contact_name', 'emergency_contact_number',
                'bib_number', 'price_paid', 'discount_code', 'discount_amount', 'credit_used', 'free_kit', 'status', 'admin_notes',
                'waiver_agreed', 'terms_agreed', 'created_at', 'updated_at',
            ]);

            foreach ($registrations as $reg) {
                fputcsv($handle, [
                    $reg->id,
                    $reg->group?->reference_code ?? '',
                    $reg->group?->participant_count ?? '',
                    $reg->raceCategory->race->name ?? '',
                    $reg->raceCategory->name ?? '',
                    $reg->first_name,
                    $reg->last_name,
                    $reg->sex,
                    $reg->email,
                    $reg->mobile_number,
                    $reg->birthdate?->format('Y-m-d'),
                    $reg->address,
                    $reg->nationality,
                    $reg->affiliation,
                    $reg->shirt_size,
                    $reg->emergency_contact_name,
                    $reg->emergency_contact_number,
                    $reg->formatted_bib,
                    $reg->price_paid,
                    $reg->discountCode?->code ?? '',
                    $reg->discount_amount,
                    $reg->credit_amount,
                    $reg->usedFreeKit() ? 'yes' : 'no',
                    $reg->status,
                    $reg->admin_notes,
                    $reg->waiver_agreed ? 'yes' : 'no',
                    $reg->terms_agreed  ? 'yes' : 'no',
                    $reg->created_at->toDateTimeString(),
                    $reg->updated_at->toDateTimeString(),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    // View a single registration
    public function show(Registration $registration)
    {
        $registration->load([
            'raceCategory.race',
            'paymentProof',
            'discountCode',
            'creditUses.raceVolunteer.race',
            'group.discountCode',
            'group.registrations.raceCategory',
        ]);

        $categories = RaceCategory::where('race_id', $registration->raceCategory->race_id)
            ->where('id', '!=', $registration->race_category_id)
            ->orderBy('price')
            ->get();

        return view('admin.registrations.show', compact('registration', 'categories'));
    }

    // Edit participant details. Category and payment proof are deliberately not editable.
    public function edit(Registration $registration)
    {
        $registration->load('raceCategory');

        return view('admin.registrations.edit', [
            'registration' => $registration,
            'shirtSizes'   => self::SHIRT_SIZES,
        ]);
    }

    public function update(Request $request, Registration $registration)
    {
        // Only these keys are written, so status, bib, pricing and category cannot be changed from here.
        $validated = $request->validate([
            'first_name'               => 'required|string|max:255',
            'last_name'                => 'required|string|max:255',
            'sex'                      => 'required|in:male,female',
            'email'                    => 'required|email|max:255',
            'mobile_number'            => 'required|string|max:20',
            'birthdate'                => 'required|date|before:today',
            'address'                  => 'required|string|max:255',
            'nationality'              => 'required|string|max:100',
            'affiliation'              => 'nullable|string|max:255',
            'shirt_size'               => 'required|in:' . implode(',', self::SHIRT_SIZES),
            'emergency_contact_name'   => 'required|string|max:255',
            'emergency_contact_number' => 'required|string|max:20',
        ]);

        $registration->update($validated);

        return redirect()
            ->route('admin.registrations.show', $registration)
            ->with('success', 'Participant details updated.');
    }

    // Approve registration and assign bib number
    public function approve(Registration $registration)
    {
        // One transfer covers a whole group, so its payment has to be recorded on the
        // group before any member can be approved. Bulk approval lives on the group page.
        if ($registration->isBlockedByGroupPayment()) {
            return back()->with(
                'error',
                "This runner is part of group {$registration->group->reference_code}, whose payment has not been recorded yet."
            );
        }

        if (! $this->approveOne($registration)) {
            return back()->with('error', 'The volunteer credit this entry used has expired or paid for another entry, so it was not approved. Ask them to register again.');
        }

        // Approving the last outstanding member finishes the group, so the organizer
        // recap fires from here too, not only from the bulk action.
        $summarySent = $registration->group
            ? GroupSummaryNotifier::sendIfComplete($registration->group)
            : false;

        return back()->with(
            'success',
            "Registration approved. Bib #{$registration->bib_number} assigned."
            . ($summarySent ? " Group summary emailed to {$registration->group->organizer_email}." : '')
        );
    }

    /** False when a rejected entry's volunteer credit is gone, so it can't be approved as it was. */
    private function approveOne(Registration $registration): bool
    {
        $approved = DB::transaction(function () use ($registration) {
            // Rejecting gave the credit back, so approving has to take it again. Category first, then the
            // user: the same order as a new entry, so the two can't block each other.
            RaceCategory::whereKey($registration->race_category_id)->lockForUpdate()->first();
            $owners = $registration->creditUses()->with('raceVolunteer.application')->get()->pluck('raceVolunteer.application.user_id')->filter();
            User::whereKey($owners)->orderBy('id')->lockForUpdate()->get();

            if ($registration->fresh()->status === 'rejected' && ! VolunteerCredits::canHoldAgain($registration)) {
                return false;
            }

            $registration->status = 'approved';
            $registration->assignBibNumber();

            return true;
        });

        if (! $approved) {
            return false;
        }

        // Update payment proof status
        $registration->paymentProof?->update([
            'status'      => 'verified',
            'verified_at' => now(),
        ]);

        Mail::to($registration->email)->send(new RegistrationApproved($registration));

        return true;
    }

    // Reject registration
    public function reject(Request $request, Registration $registration)
    {
        $request->validate([
            'admin_notes' => 'required|string|max:1000',
        ]);

        $registration->update([
            'status'      => 'rejected',
            'admin_notes' => $request->admin_notes,
        ]);

        $registration->paymentProof?->update(['status' => 'rejected']);

        Mail::to($registration->email)->send(new RegistrationRejected($registration));

        return back()->with('success', 'Registration rejected.');
    }

    // Resend approval confirmation email for approved registrations
    public function resendEmail(Registration $registration)
    {
        abort_unless($registration->status === 'approved', 403, 'Only approved registrations can have the confirmation email resent.');

        Mail::to($registration->email)->send(new RegistrationApproved($registration));

        return back()->with('success', "Confirmation email resent to {$registration->email}.");
    }

    // Update bib number manually
    public function updateBib(Request $request, Registration $registration)
    {
        $request->validate([
            'bib_number' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request, $registration) {
            // Same category lock as automatic assignment, so the check and the write can't be raced.
            RaceCategory::whereKey($registration->race_category_id)->lockForUpdate()->first();

            $holder = Registration::where('race_category_id', $registration->race_category_id)
                ->where('bib_number', $request->bib_number)
                ->whereKeyNot($registration->getKey())
                ->first();

            if ($holder) {
                $bib = $registration->raceCategory->bib_start_number . '-' . str_pad($request->bib_number, 3, '0', STR_PAD_LEFT);

                throw ValidationException::withMessages([
                    'bib_number' => "Bib {$bib} is already taken by {$holder->first_name} {$holder->last_name}.",
                ]);
            }

            $registration->update(['bib_number' => $request->bib_number]);
        });

        return back()->with('success', 'Bib number updated.');
    }

    // Move a registration to another category (upgrade or downgrade). Approved runners get
    // the next bib in the new category; the change is logged in admin notes. No refunds.
    public function changeCategory(Request $request, Registration $registration)
    {
        if ($registration->status === 'rejected') {
            return back()->with('error', 'Rejected registrations cannot change category.');
        }

        $registration->load('raceCategory');

        $validated = $request->validate([
            'race_category_id' => ['required', Rule::exists('race_categories', 'id')->where('race_id', $registration->raceCategory->race_id), Rule::notIn([$registration->race_category_id])],
            'amount_added'     => 'required|numeric|min:0|max:100000',
            'note'             => 'nullable|string|max:500',
        ], [
            'race_category_id.exists' => 'Pick a category from the same race.',
            'race_category_id.not_in' => 'Pick a category different from the current one.',
        ]);

        $oldCategory = $registration->raceCategory;
        $newCategory = RaceCategory::findOrFail($validated['race_category_id']);
        $oldBib      = $registration->formatted_bib;
        $oldPaid     = (float) ($registration->price_paid ?? $oldCategory->price);
        $newPaid     = round($oldPaid + (float) $validated['amount_added'], 2);

        DB::transaction(function () use ($registration, $newCategory, $newPaid) {
            $registration->race_category_id = $newCategory->id;
            $registration->price_paid = $newPaid;

            // Only runners who already hold a bib get a new one; the rest are assigned one on approval.
            if ($registration->bib_number) {
                $registration->bib_number = Registration::nextBibNumberFor($newCategory->id);
            }

            $registration->save();
        });

        $registration->setRelation('raceCategory', $newCategory);
        $newBib = $registration->formatted_bib;

        // One block per change: a header line, then "Label: value" lines. Blocks are separated by
        // a blank line so the show page can render each as its own entry.
        $peso = fn (float $amount) => '₱' . number_format($amount, 2);
        $entry = array_filter([
            'Category change · ' . now()->format('M j, Y g:i A') . ' · ' . $request->user()->name,
            "Category: {$oldCategory->name} → {$newCategory->name}",
            $oldBib ? "Bib: {$oldBib} → {$newBib}" : null,
            "Paid: {$peso($oldPaid)} → {$peso($newPaid)} (+{$peso((float) $validated['amount_added'])})",
            filled($validated['note'] ?? null) ? 'Note: ' . str_replace(["\r\n", "\n"], ' ', $validated['note']) : null,
        ]);

        $registration->update([
            'admin_notes' => trim(($registration->admin_notes ? $registration->admin_notes . "\n\n" : '') . implode("\n", $entry)),
        ]);

        return back()->with(
            'success',
            "Moved to {$newCategory->name}." . ($newBib ? " New bib {$newBib}." : '') . " Total paid {$peso($newPaid)}."
        );
    }
}
