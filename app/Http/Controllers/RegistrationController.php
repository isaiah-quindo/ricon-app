<?php

namespace App\Http\Controllers;

use App\Enums\RaceStatus;
use App\Mail\RegistrationReceived;
use App\Models\DiscountCode;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\PaymentProof;
use App\Models\User;
use App\Services\GroupPricing;
use App\Services\VolunteerCredits;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Two separate journeys share this controller:
 *
 *  - individual (`/register/{race}`)       one participant, one optional discount code
 *  - group      (`/register/{race}/group`) 5+ participants, automatic volume discount, no codes
 *
 * Keeping them apart is what lets the pricing stay simple: a discount code and a
 * group discount can never apply to the same submission, so there is nothing to
 * reconcile between them.
 */
class RegistrationController extends Controller
{
    // Hard ceiling on party size for a single submission.
    private const MAX_PARTICIPANTS = 20;

    // A group has to be at least this big; anything smaller registers individually.
    private const MIN_GROUP_PARTICIPANTS = 5;

    // A form loaded before the fee goes up keeps its price this long after it,
    // so a payment already sent still matches what the runner was shown.
    private const PRICE_GRACE_HOURS = 2;

    // ------------------------------------------------------------------
    // Which race
    // ------------------------------------------------------------------

    /** Straight to the form when one race is open, otherwise a list or a "closed" note. */
    public function index()
    {
        $races = Race::registrationOpen()->orderBy('starts_on')->get();

        return $races->count() === 1
            ? redirect()->route('registration.create', $races->first())
            : view('registration.index', ['races' => $races]);
    }

    // ------------------------------------------------------------------
    // Individual
    // ------------------------------------------------------------------

    public function create(Race $race)
    {
        if ($closed = $this->closedPage($race)) {
            return $closed;
        }

        $user    = $this->knownUser();
        $credits = VolunteerCredits::forUser($user);
        $data    = $this->formData($race);
        $usable  = $credits->balance() > 0 || ($credits->kits() && $data['categories']->contains('free_kit', true));

        return view('registration.create', [
            ...$data,
            'runners' => $this->pastRunners(),
            'rewards' => ! $usable ? null : [
                'balance' => $credits->balance(),
                'kits'    => $credits->kits(),
                'email'   => $user->email,
                'useBy'   => $credits->expiresOn()->format('F j, Y'),
            ],
        ]);
    }

    public function store(Request $request, Race $race): RedirectResponse
    {
        $this->ensureCanRegister($race);

        $validated = $request->validate(
            [
                ...$this->participantRules($race, 1, 1),
                'discount_code'    => 'nullable|string|max:50',
                'use_reward'       => 'nullable|in:credit,kit',
                // Not needed when a volunteer reward covers everything. Checked again below, once the total is known.
                'proof_of_payment' => [Rule::requiredIf(! $request->filled('use_reward')), 'nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            ],
            [],
            $this->attributeNames($request, prefixWithNumber: false),
        );

        $participants  = array_values($validated['participants']);
        $submittedCode = $request->input('discount_code');
        $paymentMethod = $validated['payment_method'] ?? null;
        $pricedAt      = $this->pricedAt($request->input('quoted_at'));

        // Cheap early exit so a submission for a full category never uploads a receipt.
        $this->ensureSlotsAvailable($participants);

        $reward   = $validated['use_reward'] ?? null;
        $user     = $this->knownUser();
        $shown    = $request->input('credit_shown');
        $proof    = $request->file('proof_of_payment');
        $allocate = function () use ($participants, $submittedCode, $pricedAt, $reward, $user, $shown, $proof) {
            $discountCode = $submittedCode ? $this->resolveCode($submittedCode, $participants[0]) : null;
            $pricing      = GroupPricing::make($participants, $discountCode, $pricedAt);
            $credits      = VolunteerCredits::forUser($user);
            $allocation   = $pricing->allocations()[0];

            if ($reward) {
                $credit = $this->rewardAmount($reward, $credits, $participants[0], $allocation['price_paid'], $user, (bool) $submittedCode);
                $allocation['credit_amount'] = $credit ?: null;
                $allocation['price_paid']    = round($allocation['price_paid'] - $credit, 2);

                // They may have paid the difference already, so never change it without telling them.
                if ($credit < (float) (is_numeric($shown) ? $shown : 0)) {
                    throw ValidationException::withMessages(['use_reward' => 'Your volunteer credit changed while you were filling in the form, so nothing was submitted. Check the new total.']);
                }
            }

            $covered = ! empty($allocation['credit_amount']) && $allocation['price_paid'] <= 0;

            if (! $covered && ! $proof) {
                throw ValidationException::withMessages(['proof_of_payment' => 'Upload your proof of payment for the ' . VolunteerCredits::peso($allocation['price_paid']) . ' left to pay.']);
            }

            return [$allocation, $discountCode, $pricing, $credits, $covered];
        };

        // Another early exit, which also decides whether there is a receipt to upload.
        $covered = DB::transaction($allocate)[4];

        // Upload before opening the transaction. A failed upload then leaves nothing
        // behind, whereas a failed transaction only orphans an unreferenced S3 object.
        $path = $covered ? null : PaymentProof::storeFile($proof, 'payment_proofs');

        $entries = DB::transaction(function () use ($participants, $path, $paymentMethod, $allocate, $reward, $user) {
            $this->ensureSlotsAvailable($participants, lock: true);

            // Two forms from the same account wait for each other here, so credit is only spent once.
            if ($reward && $user) {
                User::whereKey($user->id)->lockForUpdate()->first();
            }

            [$allocation, $discountCode, $pricing, $credits, $covered] = $allocate();

            if (! $covered && ! $path) {
                throw ValidationException::withMessages(['use_reward' => 'Your volunteer credit changed while you were submitting, so nothing was saved. Check the new total.']);
            }

            // No RegistrationGroup here. Groups start at five people, so a party of one
            // is just a registration with its own payment proof.
            $entries = $this->createRegistrations($participants, [$allocation], null, $covered ? null : $path, $paymentMethod);

            if (! empty($allocation['credit_amount'])) {
                $credits->spend($entries[0], $reward, (float) $allocation['credit_amount']);
            }

            if ($pricing->discountSource() === 'code') {
                $discountCode->increment('used_count');
            }

            return $entries;
        });

        $this->emailReceipts($race, $entries);

        return redirect()->route('registration.success', $race)
            ->with('nothing_to_pay', $covered)
            ->with('success', 'Registration submitted successfully!');
    }

    /** Pesos one volunteer reward takes off this entry, or a message saying why it can't be used. */
    private function rewardAmount(string $reward, VolunteerCredits $credits, array $participant, float $due, ?User $user, bool $hasCode): float
    {
        $category = RaceCategory::find($participant['race_category_id']);
        $problem  = match (true) {
            $reward === 'credit' && $credits->balance() <= 0 => 'You have no volunteer credit to use.',
            $reward === 'kit' && $credits->kits() === 0      => 'You have no free race kit to use.',
            strtolower($participant['email']) !== strtolower($user->email) => "Volunteer rewards are only for your own entry, so use your account's email: {$user->email}.",
            $reward === 'kit' && ! $category->free_kit => "A free race kit doesn't cover {$category->name}.",
            $reward === 'kit' && $hasCode => 'Remove the discount code to use your free race kit. The kit already covers the whole fee.',
            default => null,
        };

        if ($problem) {
            throw ValidationException::withMessages(['use_reward' => $problem]);
        }

        return $reward === 'kit' ? $due : min($credits->balance(), $due);
    }

    // ------------------------------------------------------------------
    // Group
    // ------------------------------------------------------------------

    public function createGroup(Race $race)
    {
        if ($closed = $this->closedPage($race)) {
            return $closed;
        }

        return view('registration.group', [
            ...$this->formData($race),
            'initialParticipants'  => self::MIN_GROUP_PARTICIPANTS,
            'minParticipants'      => self::MIN_GROUP_PARTICIPANTS,
            'maxParticipants'      => self::MAX_PARTICIPANTS,
            'organizer'            => $this->pastOrganizer(),
        ]);
    }

    public function storeGroup(Request $request, Race $race): RedirectResponse
    {
        $this->ensureCanRegister($race);

        $validated = $request->validate(
            [
                ...$this->participantRules($race, self::MIN_GROUP_PARTICIPANTS, self::MAX_PARTICIPANTS),
                // Whoever booked the group. Not necessarily one of the runners.
                'organizer.name'   => 'required|string|max:255',
                'organizer.email'  => 'required|email|max:255',
                'organizer.mobile' => 'required|string|max:20',
                'organizer.team'   => 'nullable|string|max:255',
            ],
            ['participants.min' => 'Group registration is for :min participants or more. Please register individually instead.'],
            [
                ...$this->attributeNames($request),
                'organizer.name'   => 'organizer name',
                'organizer.email'  => 'organizer email address',
                'organizer.mobile' => 'organizer mobile number',
                'organizer.team'   => 'organizer team / club',
            ],
        );

        // Any discount_code in the payload is ignored rather than rejected, so a stale
        // or hand-crafted field can never influence the price on this page.
        return $this->persist(
            race: $race,
            participants: array_values($validated['participants']),
            proof: $request->file('proof_of_payment'),
            paymentMethod: $validated['payment_method'] ?? null,
            organizer: $validated['organizer'],
            pricedAt: $this->pricedAt($request->input('quoted_at')),
        );
    }

    // ------------------------------------------------------------------
    // Persistence
    // ------------------------------------------------------------------

    /** Group registration: one RegistrationGroup recording the transaction, plus N runners. */
    private function persist(
        Race $race,
        array $participants,
        UploadedFile $proof,
        ?string $paymentMethod,
        array $organizer,
        CarbonImmutable $pricedAt,
    ): RedirectResponse {
        $this->ensureSlotsAvailable($participants);

        $path = PaymentProof::storeFile($proof, 'payment_proofs');

        [$group, $entries] = DB::transaction(function () use ($participants, $path, $paymentMethod, $organizer, $pricedAt) {
            $this->ensureSlotsAvailable($participants, lock: true);

            $pricing = GroupPricing::make($participants, time: $pricedAt);

            $group = RegistrationGroup::create([
                'reference_code'            => RegistrationGroup::generateReferenceCode(),
                'leader_email'              => $participants[0]['email'],
                'organizer_name'            => $organizer['name'],
                'organizer_email'           => $organizer['email'],
                'organizer_mobile'          => $organizer['mobile'],
                'organizer_team'            => $organizer['team'] ?? null,
                'participant_count'         => $pricing->count(),
                'subtotal'                  => $pricing->subtotal(),
                'group_discount_percentage' => $pricing->groupPercentage(),
                'discount_source'           => $pricing->discountSource(),
                'discount_total'            => $pricing->discountTotal(),
                'total_due'                 => $pricing->totalDue(),
                'payment_method'            => $paymentMethod,
                'payment_status'            => 'pending',
            ]);

            return [$group, $this->createRegistrations($participants, $pricing->allocations(), $group, $path, $paymentMethod)];
        });

        $this->emailReceipts($race, $entries, $group);

        // The reference also rides in the URL so a page refresh does not lose it.
        return redirect()->route('registration.success', [$race, 'ref' => $group->reference_code])
            ->with('group_reference', $group->reference_code)
            ->with('participant_count', $group->participant_count)
            ->with('success', 'Registration submitted successfully!');
    }

    /**
     * Creates a Registration per participant, each with its own PaymentProof row.
     *
     * A group shares one uploaded receipt across those rows so the per-person admin
     * approve/reject flow keeps working unchanged; an individual simply has one.
     *
     * @param  array<int, array{price_paid: float, discount_amount: float|null, discount_code_id: string|null, credit_amount?: float|null}>  $allocations
     * @return Collection<int, Registration>
     */
    private function createRegistrations(
        array $participants,
        array $allocations,
        ?RegistrationGroup $group,
        ?string $path,
        ?string $paymentMethod,
    ): Collection {
        return collect($participants)->map(function ($participant, $i) use ($allocations, $group, $path, $paymentMethod) {
            $registration = Registration::create([
                ...$participant,
                ...$allocations[$i],
                'registration_group_id' => $group?->id,
                'waiver_agreed'         => true,
                'terms_agreed'          => true,
                'status'                => 'payment_submitted',
            ]);

            // Nothing was paid when a volunteer reward covered the whole fee.
            if ($path) {
                PaymentProof::create([
                    'registration_id' => $registration->id,
                    'image_path'      => $path,
                    'payment_method'  => $paymentMethod,
                    'status'          => 'pending',
                ]);
            }

            return $registration;
        });
    }

    /**
     * One email per address, however many runners share it. Sent after the page loads, so a
     * group of 20 isn't kept waiting and a mail problem never loses an entry.
     */
    private function emailReceipts(Race $race, Collection $entries, ?RegistrationGroup $group = null): void
    {
        $byEmail   = $entries->each->load('raceCategory')->groupBy(fn ($entry) => strtolower($entry->email));
        $organizer = $group ? strtolower($group->organizer_email) : null;

        if ($organizer && ! $byEmail->has($organizer)) {
            $byEmail[$organizer] = collect();
        }

        defer(function () use ($race, $byEmail, $organizer, $group) {
            foreach ($byEmail as $email => $own) {
                rescue(fn () => Mail::to($email)->send(new RegistrationReceived($race, $email, $own, $email === $organizer ? $group : null)));
            }
        });
    }

    /**
     * Rejects the submission if any chosen category lacks room for everyone picking it.
     *
     * With $lock (inside the transaction) the category rows are locked first, so two
     * submissions racing for the last slot are counted one after the other. The same
     * row lock serialises bib assignment in Registration::nextBibNumberFor().
     */
    private function ensureSlotsAvailable(array $participants, bool $lock = false): void
    {
        $requested = collect($participants)->countBy('race_category_id');

        $categories = RaceCategory::whereKey($requested->keys())
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get();

        $errors = [];

        foreach ($categories as $category) {
            $remaining = $category->remainingSlots();
            $wanted    = $requested[$category->id];

            if ($wanted <= $remaining) {
                continue;
            }

            // Pin the message to the first runner in that category so it shows on their card.
            $index = collect($participants)->search(fn ($p) => $p['race_category_id'] === $category->id);

            $errors["participants.{$index}.race_category_id"] = match (true) {
                $remaining === 0 => "{$category->name} slots are full. Please choose another category.",
                default          => "{$category->name} only has {$remaining} " . str('slot')->plural($remaining)
                    . " left, but {$wanted} runners in this submission chose it.",
            };
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Locks and validates a submitted code against the single participant using it. */
    private function resolveCode(string $submittedCode, array $participant): DiscountCode
    {
        $code = DiscountCode::whereRaw('UPPER(code) = ?', [strtoupper($submittedCode)])
            ->lockForUpdate()
            ->first();

        if (! $code) {
            throw ValidationException::withMessages(['discount_code' => 'Discount code not found.']);
        }

        if ($error = $code->checkValidFor($participant['race_category_id'], $participant['email'] ?? null)) {
            throw ValidationException::withMessages(['discount_code' => $error]);
        }

        return $code;
    }

    // ------------------------------------------------------------------
    // Validation
    // ------------------------------------------------------------------

    private function participantRules(Race $race, int $min, int $max): array
    {
        return [
            'participants'                            => "required|array|min:{$min}|max:{$max}",
            'participants.*.race_category_id'         => [
                'required',
                Rule::exists('race_categories', 'id')->where('race_id', $race->id)->where('is_active', true),
            ],
            'participants.*.first_name'               => 'required|string|max:255',
            'participants.*.last_name'                => 'required|string|max:255',
            'participants.*.sex'                      => 'required|in:male,female',
            'participants.*.mobile_number'            => 'required|string|max:20',
            'participants.*.email'                    => 'required|email|max:255',
            'participants.*.birthdate'                => 'required|date|before:today',
            // The registrations.address column is a string(255), so 255 is the real ceiling.
            'participants.*.address'                  => 'required|string|max:255',
            'participants.*.nationality'              => 'required|string|max:100',
            'participants.*.affiliation'              => 'nullable|string|max:255',
            'participants.*.shirt_size'               => 'required|in:' . implode(',', Registration::SHIRT_SIZES),
            'participants.*.emergency_contact_name'   => 'required|string|max:255',
            'participants.*.emergency_contact_number' => 'required|string|max:20',
            'proof_of_payment'                        => 'required|image|mimes:jpg,jpeg,png|max:5120',
            'payment_method'                          => 'nullable|string|max:50',
            'waiver_agreed'                           => 'accepted',
            'terms_agreed'                            => 'accepted',
        ];
    }

    /**
     * Turn "participants.1.first_name" into "participant 2 first name" so the error
     * summary at the top of the form tells you which person to go fix. The individual
     * page has only one participant, so it drops the numbering.
     */
    private function attributeNames(Request $request, bool $prefixWithNumber = true): array
    {
        $fields = [
            'race_category_id'         => 'race category',
            'first_name'               => 'first name',
            'last_name'                => 'last name',
            'sex'                      => 'sex',
            'mobile_number'            => 'mobile number',
            'email'                    => 'email address',
            'birthdate'                => 'birthdate',
            'address'                  => 'home address',
            'nationality'              => 'nationality',
            'affiliation'              => 'team / affiliation',
            'shirt_size'               => 'shirt size',
            'emergency_contact_name'   => 'emergency contact name',
            'emergency_contact_number' => 'emergency contact number',
        ];

        $names = [];
        $count = max(1, count((array) $request->input('participants', [])));

        for ($i = 0; $i < $count; $i++) {
            foreach ($fields as $field => $label) {
                $names["participants.$i.$field"] = $prefixWithNumber
                    ? 'participant ' . ($i + 1) . ' ' . $label
                    : $label;
            }
        }

        $names['use_reward']       = 'volunteer reward';
        $names['proof_of_payment'] = 'proof of payment';
        $names['waiver_agreed']    = 'liability waiver';
        $names['terms_agreed']     = 'rules and conditions';

        return $names;
    }

    // ------------------------------------------------------------------
    // Shared
    // ------------------------------------------------------------------

    /** AJAX endpoint used by the individual form to price a code before submit. */
    public function validateDiscount(Request $request, Race $race)
    {
        $this->ensureCanRegister($race);

        $data = $request->validate([
            'code'             => 'required|string|max:50',
            'race_category_id' => ['required', Rule::exists('race_categories', 'id')->where('race_id', $race->id)],
            'email'            => 'nullable|email',
            'quoted_at'        => 'nullable|string',
        ]);

        $code = DiscountCode::whereRaw('UPPER(code) = ?', [strtoupper($data['code'])])->first();
        if (! $code) {
            return response()->json(['valid' => false, 'message' => 'Code not found.'], 404);
        }

        if ($error = $code->checkValidFor($data['race_category_id'], $data['email'] ?? null)) {
            return response()->json(['valid' => false, 'message' => $error], 422);
        }

        $category = RaceCategory::findOrFail($data['race_category_id']);
        $price    = $category->priceAt($this->pricedAt($data['quoted_at'] ?? null));
        $discount = $code->computeDiscount($price);

        return response()->json([
            'valid'      => true,
            'code'       => $code->code,
            'percentage' => (float) $code->discount_percentage,
            // Every category the code covers, so the form can keep the total correct
            // if the runner switches distance without re-checking the code.
            'race_category_ids' => $code->raceCategoryIds(),
            'base_price'        => $price,
            'discount_amount'   => $discount,
            'total'             => max(0, $price - $discount),
        ]);
    }

    public function success(Request $request, Race $race)
    {
        abort_if($race->status === RaceStatus::Draft && ! $this->isAdmin(), 404);

        // Prefer the flash, but fall back to ?ref= so a refresh still shows the
        // reference code. The lookup keeps an arbitrary ?ref= from being echoed back.
        $group = null;
        if ($reference = $request->query('ref')) {
            $group = RegistrationGroup::where('reference_code', $reference)->first();
        }

        return view('registration.success', [
            'race'             => $race,
            'groupReference'   => session('group_reference', $group?->reference_code),
            'participantCount' => (int) session('participant_count', $group?->participant_count ?? 1),
        ]);
    }

    private function isAdmin(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    /** Who to fill the forms in for: a verified account, but not an admin, who enters other people. */
    private function knownUser(): ?User
    {
        $user = auth()->user();

        return $user?->hasVerifiedEmail() && ! $this->isAdmin() ? $user : null;
    }

    /** @return Collection<int, array> Each runner on this account, from their latest entry, newest first, then the account's owner if they're new. */
    private function pastRunners(): Collection
    {
        $user = $this->knownUser();
        $name = fn (array $runner) => mb_strtolower("{$runner['first_name']} {$runner['last_name']}");

        return collect($user?->raceEntries()->latest()->get())
            ->map(fn ($entry) => [
                ...array_map(fn ($value) => $value ?? '', $entry->only([
                    'first_name', 'last_name', 'sex', 'mobile_number', 'email', 'address', 'nationality',
                    'affiliation', 'shirt_size', 'emergency_contact_name', 'emergency_contact_number',
                ])),
                'birthdate' => $entry->birthdate->toDateString(),
            ])
            ->when($user?->first_name, fn ($runners) => $runners->push($this->ownDetails($user)))
            ->unique($name)
            ->values();
    }

    /** What the account knows about its owner. Accounts made before first and last names were asked have none. */
    private function ownDetails(User $user): array
    {
        $volunteer = $user->volunteerApplications()->latest()->first();
        $size      = $volunteer?->shirt_size === 'XXL' ? '2XL' : $volunteer?->shirt_size;

        return array_filter([
            'first_name'    => $user->first_name,
            'last_name'     => $user->last_name,
            'email'         => $user->email,
            'mobile_number' => $volunteer?->mobile_number,
            'shirt_size'    => in_array($size, Registration::SHIRT_SIZES) ? $size : null,
        ]);
    }

    private function pastOrganizer(): array
    {
        if (! $user = $this->knownUser()) {
            return [];
        }

        $group = $user->organizedGroups()->latest()->first();

        return [
            'name'   => $user->name,
            'email'  => $user->email,
            'mobile' => $group?->organizer_mobile ?? $user->raceEntries()->latest()->value('mobile_number'),
            'team'   => $group?->organizer_team,
        ];
    }

    /** What the public sees instead of the form. Admins always get the form, for previews and late entries. */
    private function closedPage(Race $race)
    {
        if ($race->isRegistrationOpen() || $this->isAdmin()) {
            return null;
        }

        abort_if($race->status === RaceStatus::Draft, 404);

        return response()->view('registration.closed', ['race' => $race]);
    }

    private function ensureCanRegister(Race $race): void
    {
        if (! $race->isRegistrationOpen() && ! $this->isAdmin()) {
            throw ValidationException::withMessages([
                'race' => "Registration for {$race->name} is not open. If you already paid, email {$race->contact_email}.",
            ]);
        }
    }

    private function formData(Race $race): array
    {
        // After a validation error the form keeps its first load time, and so its price.
        $quotedAt = old('quoted_at') ?: Crypt::encryptString(now()->toIso8601String());

        return [
            'race'       => $race,
            'categories' => $this->activeCategories($race),
            'quotedAt'   => $quotedAt,
            'pricedAt'   => $this->pricedAt($quotedAt),
        ];
    }

    /**
     * The moment to price a submission at: when its form was loaded, but no further back
     * than the grace period. Encrypted, so an old price can't be claimed by editing it.
     */
    private function pricedAt(mixed $quotedAt): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        try {
            $loaded = CarbonImmutable::parse(Crypt::decryptString(is_string($quotedAt) ? $quotedAt : ''));
        } catch (DecryptException) {
            return $now;
        }

        return $loaded->max($now->subHours(self::PRICE_GRACE_HOURS))->min($now);
    }

    private function activeCategories(Race $race)
    {
        return $race->raceCategories()->where('is_active', true)
            ->withTakenSlots()
            ->orderByRaw('CAST(distance_km AS INTEGER) DESC')
            ->get();
    }
}
