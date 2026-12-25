<?php

namespace App\Http\Controllers;

use App\Enums\RaceStatus;
use App\Models\DiscountCode;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\PaymentProof;
use App\Services\GroupPricing;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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

        return view('registration.create', $this->formData($race));
    }

    public function store(Request $request, Race $race): RedirectResponse
    {
        $this->ensureCanRegister($race);

        $validated = $request->validate(
            [...$this->participantRules($race, 1, 1), 'discount_code' => 'nullable|string|max:50'],
            [],
            $this->attributeNames($request, prefixWithNumber: false),
        );

        $participants  = array_values($validated['participants']);
        $submittedCode = $request->input('discount_code');
        $paymentMethod = $validated['payment_method'] ?? null;
        $pricedAt      = $this->pricedAt($request->input('quoted_at'));

        // Cheap early exit so a submission for a full category never uploads a receipt.
        $this->ensureSlotsAvailable($participants);

        // Upload before opening the transaction. A failed upload then leaves nothing
        // behind, whereas a failed transaction only orphans an unreferenced S3 object.
        $path = PaymentProof::storeFile($request->file('proof_of_payment'), 'payment_proofs');

        DB::transaction(function () use ($participants, $submittedCode, $path, $paymentMethod, $pricedAt) {
            $this->ensureSlotsAvailable($participants, lock: true);

            $discountCode = $submittedCode ? $this->resolveCode($submittedCode, $participants[0]) : null;
            $pricing = GroupPricing::make($participants, $discountCode, $pricedAt);

            // No RegistrationGroup here. Groups start at five people, so a party of one
            // is just a registration with its own payment proof.
            $this->createRegistrations($participants, $pricing->allocations(), null, $path, $paymentMethod);

            if ($pricing->discountSource() === 'code') {
                $discountCode->increment('used_count');
            }
        });

        return redirect()->route('registration.success', $race)
            ->with('success', 'Registration submitted successfully!');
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

        $group = DB::transaction(function () use ($participants, $path, $paymentMethod, $organizer, $pricedAt) {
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

            $this->createRegistrations($participants, $pricing->allocations(), $group, $path, $paymentMethod);

            return $group;
        });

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
     * @param  array<int, array{price_paid: float, discount_amount: float|null, discount_code_id: string|null}>  $allocations
     */
    private function createRegistrations(
        array $participants,
        array $allocations,
        ?RegistrationGroup $group,
        string $path,
        ?string $paymentMethod,
    ): void {
        foreach ($participants as $i => $participant) {
            $registration = Registration::create([
                ...$participant,
                ...$allocations[$i],
                'registration_group_id' => $group?->id,
                'waiver_agreed'         => true,
                'terms_agreed'          => true,
                'status'                => 'payment_submitted',
            ]);

            PaymentProof::create([
                'registration_id' => $registration->id,
                'image_path'      => $path,
                'payment_method'  => $paymentMethod,
                'status'          => 'pending',
            ]);
        }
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
            'participants.*.shirt_size'               => 'required|in:XS,S,M,L,XL,2XL',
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
