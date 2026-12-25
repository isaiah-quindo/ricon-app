# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Rules

- **Never read or edit `.env`** (or any `.env.*` file). If a change to environment variables is needed, do not open the file — instead, show the user the exact line(s)/key(s) to add or change, and let them apply it themselves.

## Commands

```bash
# Full setup (install deps, generate key, migrate, build assets)
composer run setup

# Development (Laravel serve + queue + pail logs + Vite, all concurrent)
composer run dev

# Run tests
composer run test

# Individual dev servers
php artisan serve
npm run dev
npm run build

# Database
php artisan migrate
php artisan migrate:fresh --seed
```

## Architecture

**Ricon** is a Laravel 13 event registration app for trail running races. Each race has its own categories, registration form, payment details, waiver and rules. Participants register publicly; admins approve/reject via a protected panel.

The home page, `/races` and `/races/{race}` are built from the races in the admin. TGC 100 2026 has its own static pages at `/races/tgc100-2026`. Live tracking, training, grant and shop are still specific to The Great Cordillera 100 (TGC 100).

### Status Flow
`pending` → `payment_submitted` → `approved` / `rejected`

On approval, `Registration::assignBibNumber()` auto-assigns the next sequential bib within the race category, starting from `race_categories.bib_start_number`. The formatted bib (e.g. `100-001`) is via `getFormattedBibAttribute()`.

### Models & Key Fields
- **Race** — one event. `slug` (fixed after creation), dates, `status` (`draft`/`open`/`closed`, `App\Enums\RaceStatus`), optional registration open/close times, payment details, Markdown `waiver` and `rules`. `isRegistrationOpen()` decides public access; admins can always use the form. The waiver locks after the first registration. Admin times are typed in `Race::TIMEZONE` and stored in UTC.
- **RaceCategory** — belongs to a `Race`; `slug` is unique within the race and fixed after creation (live tracking looks it up). `price` (regular fee), `early_birds` (JSON list of `{price, ends_at}`), `late_price`, `late_starts_at`, `max_slots`, `bib_start_number`, `is_active`. Only active categories appear on the public registration form. Always get the fee from `priceAt($time)`, never `price` directly.
- A registration's race comes from its category; there is no `race_id` on registrations. Filter with the `forRace(?Race)` scope.
- **Registration** — UUID PK. Belongs to `RaceCategory` and has one `PaymentProof`. Status tracked via `status` column. `reviewed_by` FK to `users`.
- **RaceVolunteer** — one approved `VolunteerApplication` helping at one `Race`: availability, preferred roles, status (`App\Enums\RaceVolunteerStatus`) and role. `availability` is when they said they're free; `schedule` is the times an admin confirmed (build it with `Race::volunteerSlots()`). `emailed_status`/`emailed_role_id`/`emailed_schedule` hold what they were last emailed, and decide who still needs an email. The volunteer's dashboard shows the current status and role as soon as an admin saves them. Volunteering opens separately from registration: use `Race::isVolunteeringOpen()`.
- **Volunteer credits** — an admin records `race_volunteers.hours` from the first volunteer day (`Race::hoursFrom()`), which saves the `reward` (`credit` with `reward_amount`, or `kit`, free entry in categories with `free_kit`). `Services\VolunteerCredits` is the only place that works out balances, use-by dates and spending: there is no stored balance. `VolunteerCreditUse` links a reward to the entry it paid for, and uses on rejected entries don't count. What hours earn is set per race on the Rewards page (`Admin\VolunteerRewardController`); new races copy the race before. Lock the category, then the user, before spending. Individual entries only, under the volunteer's own email.
- **VolunteerApplication** — a person's application, and their volunteer record once approved. `volunteer_number` (shown as `RV-0001` by `volunteer_code`) is given on approval by `assignVolunteerNumber()` and never reused.
- **VolunteerRole** — one list shared by every race, the application form and `/volunteer`. Added, edited and removed from a race's Roles and Days page (`Admin\VolunteerRoleController`). A removed role that was ever used is kept with `is_active = false`, so past races and applications keep its name.
- **DiscountCode** — covers either every race (`all_races`, including future categories) or chosen categories within one race. Check with `appliesTo($categoryId)`, never the pivot directly.
- **Registration money** — `price_paid` is what was really paid, `discount_amount` the code or group discount, `credit_amount` the volunteer reward. An entry fully covered by a reward has no `PaymentProof`.
- **PaymentProof** — image stored on AWS S3 (`payment_proofs/` directory), status: `pending/verified/rejected`.
- **User** — `first_name` and `last_name` are asked on every form that creates an account (`User::NAME_RULES`) and set `name`, the full name. Older accounts only have `name`. Holds admins, volunteers (`role = 'volunteer'`) and runners (`role = 'user'`). Admin access is checked via `role === 'admin'` in `EnsureAdmin` middleware. A runner's entries are found by verified email with `raceEntries()` and `organizedGroups()`; there is no `user_id` on registrations. Only use those behind `auth` + `verified`.

### Routes
- **Public:** `/`, `/races`, `/races/{race}` (`RaceController`; drafts are for admins only), `/races/tgc100-2026/*` (static views; `/rules`, `/faqs`, `/runners-handbook` and `/race-category/*` redirect there), `/about`, `/register` (goes to the open race, or lists them), `/register/{race}` (GET/POST), `/register/{race}/group`, `/register/{race}/success` (`/register-admin` redirects to `/register`)
- **Admin** (`auth` + `EnsureAdmin` middleware, prefix `/admin`): dashboard, registrations index/show/approve/reject/bib/export, races CRUD and status, `/races/{race}/registrations` and `/races/{race}/registration-groups` (tabs inside a race, same controllers as the all-races lists), race-categories (created under a race)
- **Everyone's own page:** `/dashboard` (`UserDashboardController`) for runners and volunteers alike: a volunteer is a user with extra sections, so never give them a separate page. `/account` (`AccountDetailsController`) is their password, plus volunteer details. `/my-races` and `/volunteer/dashboard` redirect there
- **Runners:** `/my-races/{registration}/edit` (`MyRacesController`) and `/my-races/account` (creates their account from the link in race emails, `RunnerAccountController` + `Services\RunnerAccountLink`). Never show runners `admin_notes`. Runners can edit a few fields until `Race::runnerEditsUntil()`. Shirt sizes are ordered early, so only admins can change them, for runners and volunteers alike
- **Auth** (`routes/auth.php`): login at `/login`, account sign-up at `/signup` (`/user-register` redirects there)

### Controllers
- `RaceController` — public home page, race list and race page. Link to a race with `Race::publicUrl()`, which knows the races with static pages (`config/races.php`). List races with the `upcoming()` and `past()` scopes, which leave out drafts
- `RegistrationController` — public form create/store/success; `store()` uploads payment proof to S3
- `Admin\RegistrationController` — index (filterable by category/status/shirt_size/sex/age_group), approve/reject (sends email via `RegistrationApproved`/`RegistrationRejected` Mailables), CSV export
- `Admin\RaceController` — races CRUD, open/close; `show` is the race's Overview tab (stat cards)
- `Admin\RaceCategoryController` — the race's Categories tab, create/edit/delete; deleting is blocked once a category has registrations
- `Admin\VolunteerController` — the list of accepted volunteers (approved applications). Deciding on them is `Admin\VolunteerApplicationController`
- `Admin\RaceVolunteerController`, `RaceVolunteerSetupController`, `RaceVolunteerEmailController` — a race's Volunteers tab: people and roles, roles and days needed, hours worked, saved per person in the table (`RaceVolunteerHoursController`), and the three previewed emails. Only the email controller sends mail. `UserDashboardController`, `VolunteerOfferController` and `AccountDetailsController` are the volunteer's side
- `Admin\DashboardController` — across all races: what needs attention, open races, revenue. One race's numbers belong on its Overview tab

### Views & Frontend
- **Admin views** extend `layouts/admin.blade.php`
- **Public views** extend `layouts/public.blade.php`. Signed-in runner and volunteer pages extend `layouts/account.blade.php`: no public links and no Meta Pixel
- Never use the browser's `confirm()`. Put `data-confirm` on the form or submit button (`components/confirm-dialog.blade.php`), or use `x-confirm-modal` when there is no form
- Use **PrelineUI** (CDN) + **Tailwind CSS v3** + **Alpine.js** for all UI
- Tailwind is configured in `tailwind.config.js` with Preline plugin; scans `resources/views/**/*.blade.php`
- Fonts: Figtree (body), Kufam (special headings)
- Public site uses dark theme with orange CTAs; admin uses gray/white theme

### Storage & Mail
- Payment proof images → AWS S3 (`s3` disk). With `APP_ENV=local` that disk is `storage/app/uploads`. Save receipts with `PaymentProof::storeFile()`, which stops the form if saving fails
- Volunteer photos → the `config('volunteer.photo_disk')` disk (`s3`, or `local` when `APP_ENV=local`). Private, served by `VolunteerPhotoController`; show them with `<x-avatar>`
- Every submission emails `RegistrationReceived` once per address, after the response (`RegistrationController::emailReceipts()`)
- Emails sent via **Resend** (`App\Mail\RegistrationApproved`, `App\Mail\RegistrationRejected`) using Markdown templates in `resources/views/emails/registration/`

### Database
- Default connection: SQLite (set `DB_CONNECTION` env for Postgres/MySQL)
- All primary keys are UUIDs
- `registrations.sex` column (renamed from `gender` in a migration — use `sex` everywhere)
