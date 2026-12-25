<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use App\Http\Controllers\RaceController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RegistrationController as AdminRegistrationController;
use App\Http\Controllers\Admin\RegistrationGroupController;
use App\Http\Controllers\Admin\RaceCategoryController;
use App\Http\Controllers\Admin\RaceController as AdminRaceController;
use App\Http\Controllers\Admin\RaceVolunteerController;
use App\Http\Controllers\Admin\RaceVolunteerEmailController;
use App\Http\Controllers\Admin\RaceVolunteerHoursController;
use App\Http\Controllers\Admin\RaceVolunteerSetupController;
use App\Http\Controllers\Admin\DiscountCodeController;
use App\Http\Controllers\Admin\TrainingSignupController;
use App\Http\Controllers\Admin\GrantApplicationController as AdminGrantApplicationController;
use App\Http\Controllers\Admin\VolunteerApplicationController as AdminVolunteerApplicationController;
use App\Http\Controllers\GrantApplicationController;
use App\Http\Controllers\VolunteerApplicationController;
use App\Http\Controllers\AccountDetailsController;
use App\Http\Controllers\VolunteerPhotoController;
use App\Http\Controllers\VolunteerOfferController;
use App\Http\Controllers\UserDashboardController;
use App\Http\Controllers\MyRacesController;
use App\Http\Controllers\RunnerAccountController;
use App\Http\Controllers\Admin\VolunteerController as AdminVolunteerController;
use App\Http\Controllers\Admin\VolunteerRewardController;
use App\Http\Controllers\Admin\VolunteerRoleController;
use App\Http\Controllers\Admin\VolunteerMembershipController as AdminVolunteerMembershipController;
use App\Http\Controllers\QuizLeadController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\TrainingProgramController;
use App\Http\Controllers\CourseRouteController;
use App\Http\Controllers\LiveTrackingController;
use App\Http\Controllers\Admin\LiveTrackingController as AdminLiveTrackingController;

// ----------------------------------------------------------
// Public Routes
// ----------------------------------------------------------

Route::get('/', [RaceController::class, 'home'])->name('home');
Route::get('/about', fn() => view('about'))->name('about');
Route::get('/partners', fn() => view('partners'))->name('partners');
Route::view('/changelog', 'changelog')->name('changelog');

Route::prefix('shop')->name('shop.')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::get('/checkout', [ShopController::class, 'checkout'])->name('checkout');
    Route::post('/checkout', [ShopController::class, 'store'])
        ->middleware('throttle:10,1')->name('store');
    Route::get('/order-received', [ShopController::class, 'success'])->name('success');
});

Route::prefix('programs')->name('programs.')->group(function () {
    Route::get('/tgc100-grant', fn() => view('programs.tgc100-grant'))->name('tgc100-grant');
    Route::post('/tgc100-grant', [GrantApplicationController::class, 'store'])
        ->middleware('throttle:10,1')->name('tgc100-grant.store');

    // The old volunteer fee page was sent out in invites, so keep that link working.
    Route::redirect('/volunteer/membership', '/volunteer');
});

// The Great Cordillera 100 of 2026 keeps its own hand-made pages. Other races use races.show.
Route::prefix('races/tgc100-2026')->name('tgc100-2026.')->group(function () {
    Route::view('/', 'races.tgc100-2026.index')->name('index');
    foreach (['100km', '60km', '21km', '10km', 'rules', 'faqs', 'handbook'] as $page) {
        Route::view("/{$page}", "races.tgc100-2026.{$page}")->name($page);
    }
    Route::get('/{slug}/route', CourseRouteController::class)
        ->whereIn('slug', ['100km', '60km', '21km', '10km'])->name('route');
    Route::post('/21km/quiz', [QuizLeadController::class, 'store'])
        ->middleware('throttle:10,1')->name('quiz');
});

// Where those pages were while the site had one race. Temporary redirects, so /rules and /faqs can be used again.
Route::redirect('/rules', '/races/tgc100-2026/rules');
Route::redirect('/faqs', '/races/tgc100-2026/faqs');
Route::redirect('/runners-handbook', '/races/tgc100-2026/handbook');
Route::redirect('/race-category/{slug}', '/races/tgc100-2026/{slug}')->whereIn('slug', ['100km', '60km', '21km', '10km']);
Route::redirect('/race-category/{slug}/route', '/races/tgc100-2026/{slug}/route')->whereIn('slug', ['100km', '60km', '21km', '10km']);

Route::get('/races', [RaceController::class, 'index'])->name('races.index');
Route::get('/races/{race:slug}', [RaceController::class, 'show'])->name('races.show');

// Live checkpoint tracking for spectators and crews. Only the 100K and 60K pass a timed checkpoint.
Route::prefix('live')->name('live.')->group(function () {
    Route::redirect('/', '/live/100km')->name('index');
    Route::get('/{slug}', [LiveTrackingController::class, 'show'])
        ->whereIn('slug', ['100km', '60km'])->name('show');
    Route::get('/{slug}/runners/{bib}', [LiveTrackingController::class, 'runner'])
        ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner');

    // Polled by open pages every 20 to 30 seconds. Read-only, so they need no session or CSRF
    // cookie, and skipping them saves a session read and write per request on race day.
    Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])->group(function () {
        Route::get('/{slug}/updates', [LiveTrackingController::class, 'centreUpdates'])
            ->whereIn('slug', ['100km', '60km'])->name('updates');
        Route::get('/{slug}/runners/{bib}/updates', [LiveTrackingController::class, 'runnerUpdates'])
            ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner.updates');
    });
});

// Links sent out before each race had its own form.
Route::redirect('/register-admin', '/register');
Route::redirect('/register-admin/group', '/register');

Route::get('/register', [RegistrationController::class, 'index'])->name('registration.index');
Route::prefix('register/{race:slug}')->name('registration.')->group(function () {
    Route::get('/', [RegistrationController::class, 'create'])->name('create');
    // Each entry emails the addresses typed in. The limit is high because many phones share one address.
    Route::post('/', [RegistrationController::class, 'store'])->middleware('throttle:30,1,race-entry')->name('store');
    // Group registration (5+ participants, volume discount, no discount codes)
    Route::get('/group', [RegistrationController::class, 'createGroup'])->name('group.create');
    Route::post('/group', [RegistrationController::class, 'storeGroup'])->middleware('throttle:30,1,race-entry')->name('group.store');
    Route::post('/validate-discount', [RegistrationController::class, 'validateDiscount'])
        ->middleware('throttle:20,1')->name('validateDiscount');
    Route::get('/success', [RegistrationController::class, 'success'])->name('success');
});

// ----------------------------------------------------------
// Everyone's own page, volunteers included. Shows that account's own records only.
// ----------------------------------------------------------

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', UserDashboardController::class)->name('dashboard');
    Route::get('/account', [AccountDetailsController::class, 'edit'])->name('account.edit');
});
Route::redirect('/my-races', '/dashboard');

// ----------------------------------------------------------
// Runners: an account from the link in a race email, then editing their entries
// ----------------------------------------------------------

Route::prefix('my-races')->name('runner.')->group(function () {
    Route::get('/account', [RunnerAccountController::class, 'create'])->name('account.create');
    Route::post('/account', [RunnerAccountController::class, 'store'])->middleware('throttle:10,1,runner-account')->name('account.store');
    Route::post('/account/resend', [RunnerAccountController::class, 'resend'])->middleware('throttle:3,1,runner-resend')->name('account.resend');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/{registration}/edit', [MyRacesController::class, 'edit'])->whereUuid('registration')->name('races.edit');
        Route::put('/{registration}', [MyRacesController::class, 'update'])->whereUuid('registration')->name('races.update');
    });
});

Route::prefix('training')->name('training.')->group(function () {
    Route::get('/', [TrainingProgramController::class, 'landing'])->name('landing');
    Route::post('/signup', [TrainingProgramController::class, 'signup'])
        ->middleware('throttle:10,1')->name('signup');
    Route::post('/resend', [TrainingProgramController::class, 'resend'])
        ->middleware('throttle:5,1')->name('resend');
    Route::get('/p/{token}', [TrainingProgramController::class, 'show'])->name('program');
});

// ----------------------------------------------------------
// Volunteers: public landing page and application, then the races they help at
// ----------------------------------------------------------

Route::prefix('volunteer')->name('volunteer.')->group(function () {
    Route::get('/', [VolunteerApplicationController::class, 'index'])->name('index');
    Route::get('/apply', [VolunteerApplicationController::class, 'create'])->name('apply');
    Route::post('/apply', [VolunteerApplicationController::class, 'store'])
        ->middleware('throttle:10,1')->name('apply.store');

    // Older links, still in emails.
    Route::redirect('/dashboard', '/dashboard');
    Route::redirect('/details', '/account');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::put('/details', [AccountDetailsController::class, 'update'])->name('details.update');
        Route::put('/photo', [VolunteerPhotoController::class, 'update'])->name('photo.update');
        Route::delete('/photo', [VolunteerPhotoController::class, 'destroy'])->name('photo.destroy');
    });

    // Not behind 'verified': admins see these too, and their emails may never have been verified.
    Route::get('/photo/{user}', [VolunteerPhotoController::class, 'show'])->middleware('auth')->name('photo.show');

    // Offering to help at one race. Approved volunteers only, checked in the controller.
    Route::middleware(['auth', 'verified'])->prefix('races/{race:slug}')->name('offer.')->group(function () {
        Route::get('/', [VolunteerOfferController::class, 'edit'])->name('edit');
        Route::put('/', [VolunteerOfferController::class, 'update'])->middleware('throttle:20,1')->name('update');
        Route::delete('/', [VolunteerOfferController::class, 'withdraw'])->name('withdraw');
    });
});

// ----------------------------------------------------------
// Admin Routes (auth protected)
// ----------------------------------------------------------

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Registrations
    Route::prefix('registrations')->name('registrations.')->group(function () {
        Route::get('/', [AdminRegistrationController::class, 'index'])->name('index');
        Route::get('/export', [AdminRegistrationController::class, 'export'])->name('export');
        Route::get('/{registration}', [AdminRegistrationController::class, 'show'])->name('show');
        Route::get('/{registration}/edit', [AdminRegistrationController::class, 'edit'])->name('edit');
        Route::put('/{registration}', [AdminRegistrationController::class, 'update'])->name('update');
        Route::post('/{registration}/approve', [AdminRegistrationController::class, 'approve'])->name('approve');
        Route::post('/{registration}/reject', [AdminRegistrationController::class, 'reject'])->name('reject');
        Route::post('/{registration}/resend-email', [AdminRegistrationController::class, 'resendEmail'])->name('resendEmail');
        Route::patch('/{registration}/bib', [AdminRegistrationController::class, 'updateBib'])->name('updateBib');
        Route::patch('/{registration}/category', [AdminRegistrationController::class, 'changeCategory'])->name('changeCategory');
    });

    // Group registrations, viewed as transactions
    Route::prefix('registration-groups')->name('registration-groups.')->group(function () {
        Route::get('/', [RegistrationGroupController::class, 'index'])->name('index');
        Route::get('/{registrationGroup}', [RegistrationGroupController::class, 'show'])->name('show');
        Route::post('/{registrationGroup}/mark-paid', [RegistrationGroupController::class, 'markPaid'])->name('markPaid');
        Route::post('/{registrationGroup}/reject-payment', [RegistrationGroupController::class, 'rejectPayment'])->name('rejectPayment');
        Route::post('/{registrationGroup}/notes', [RegistrationGroupController::class, 'updateNotes'])->name('updateNotes');
        Route::post('/{registrationGroup}/approve-all', [RegistrationGroupController::class, 'approveAll'])->name('approveAll');
        Route::post('/{registrationGroup}/resend-summary', [RegistrationGroupController::class, 'resendSummary'])->name('resendSummary');
    });

    // Races and their categories
    Route::resource('races', AdminRaceController::class)->names('races');
    Route::get('/races/{race}/registrations', [AdminRegistrationController::class, 'index'])->name('races.registrations');
    Route::get('/races/{race}/registration-groups', [RegistrationGroupController::class, 'index'])->name('races.registration-groups');
    Route::patch('/races/{race}/status', [AdminRaceController::class, 'updateStatus'])->name('races.updateStatus');
    Route::prefix('races/{race}/volunteers')->name('races.volunteers.')->scopeBindings()->group(function () {
        Route::get('/', [RaceVolunteerController::class, 'index'])->name('index');
        Route::post('/', [RaceVolunteerController::class, 'store'])->name('store');
        Route::get('/export', [RaceVolunteerController::class, 'export'])->name('export');
        Route::get('/setup', [RaceVolunteerSetupController::class, 'edit'])->name('setup');
        Route::put('/setup', [RaceVolunteerSetupController::class, 'update'])->name('setup.update');
        Route::patch('/open', [RaceVolunteerSetupController::class, 'toggle'])->name('toggle');
        Route::get('/invite', [RaceVolunteerEmailController::class, 'invite'])->name('invite');
        Route::post('/invite', [RaceVolunteerEmailController::class, 'sendInvites'])->name('invite.send');
        Route::get('/assignments', [RaceVolunteerEmailController::class, 'assignments'])->name('assignments');
        Route::post('/assignments', [RaceVolunteerEmailController::class, 'sendAssignments'])->name('assignments.send');
        Route::get('/rewards', [RaceVolunteerEmailController::class, 'rewards'])->name('rewards');
        Route::post('/rewards', [RaceVolunteerEmailController::class, 'sendRewards'])->name('rewards.send');
        Route::patch('/{raceVolunteer}', [RaceVolunteerController::class, 'update'])->name('update');
        Route::patch('/{raceVolunteer}/hours', RaceVolunteerHoursController::class)->name('hours');
    });
    Route::resource('races.race-categories', RaceCategoryController::class)
        ->only(['index', 'create', 'store'])
        ->names('races.categories');
    Route::resource('race-categories', RaceCategoryController::class)
        ->only(['edit', 'update', 'destroy'])
        ->names('race-categories');

    // Discount Codes (no destroy per org policy — retire via is_active toggle)
    Route::resource('discount-codes', DiscountCodeController::class)
        ->except(['show', 'destroy'])
        ->names('discount-codes');

    // Training Program signups
    Route::prefix('training-signups')->name('training-signups.')->group(function () {
        Route::get('/', [TrainingSignupController::class, 'index'])->name('index');
        Route::get('/export', [TrainingSignupController::class, 'export'])->name('export');
        Route::post('/{trainingSignup}/resend-link', [TrainingSignupController::class, 'resendLink'])->name('resendLink');
    });

    // TGC100 Grant applications
    Route::prefix('grant-applications')->name('grant-applications.')->group(function () {
        Route::get('/', [AdminGrantApplicationController::class, 'index'])->name('index');
        Route::get('/export', [AdminGrantApplicationController::class, 'export'])->name('export');
        Route::get('/{grantApplication}', [AdminGrantApplicationController::class, 'show'])->name('show');
    });

    // Volunteer applications
    // The shared list of roles, edited from a race's Roles and Days page.
    Route::resource('volunteer-roles', VolunteerRoleController::class)->only(['store', 'update', 'destroy']);
    Route::get('/volunteers', [AdminVolunteerController::class, 'index'])->name('volunteers.index');
    Route::get('/volunteers/export', [AdminVolunteerController::class, 'export'])->name('volunteers.export');
    Route::get('/volunteer-rewards', [VolunteerRewardController::class, 'index'])->name('volunteer-rewards.index');
    Route::put('/volunteer-rewards/{race}', [VolunteerRewardController::class, 'update'])->name('volunteer-rewards.update');

    Route::prefix('volunteer-applications')->name('volunteer-applications.')->group(function () {
        Route::get('/', [AdminVolunteerApplicationController::class, 'index'])->name('index');
        Route::get('/export', [AdminVolunteerApplicationController::class, 'export'])->name('export');
        Route::get('/{volunteerApplication}', [AdminVolunteerApplicationController::class, 'show'])->name('show');
        Route::post('/{volunteerApplication}/approve', [AdminVolunteerApplicationController::class, 'approve'])->name('approve');
        Route::get('/{volunteerApplication}/decline', [AdminVolunteerApplicationController::class, 'decline'])->name('decline');
        Route::post('/{volunteerApplication}/decline', [AdminVolunteerApplicationController::class, 'sendDecline'])->name('sendDecline');
        Route::post('/{volunteerApplication}/decline/preview', [AdminVolunteerApplicationController::class, 'previewDecline'])->name('previewDecline');
        Route::post('/{volunteerApplication}/resend-email', [AdminVolunteerApplicationController::class, 'resendEmail'])->name('resendEmail');
        Route::patch('/{volunteerApplication}/shirt-size', [AdminVolunteerApplicationController::class, 'updateShirtSize'])->name('shirt-size');
        Route::post('/{volunteerApplication}/reopen', [AdminVolunteerApplicationController::class, 'reopen'])->name('reopen');
    });

    // Volunteer membership fee confirmations
    Route::prefix('volunteer-memberships')->name('volunteer-memberships.')->group(function () {
        Route::get('/', [AdminVolunteerMembershipController::class, 'index'])->name('index');
        Route::get('/export', [AdminVolunteerMembershipController::class, 'export'])->name('export');
    });

    // Merch shop orders
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [AdminOrderController::class, 'index'])->name('index');
        Route::get('/export', [AdminOrderController::class, 'export'])->name('export');
        Route::get('/{order}', [AdminOrderController::class, 'show'])->name('show');
        Route::patch('/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('updateStatus');
        Route::post('/{order}/confirm', [AdminOrderController::class, 'confirm'])->name('confirm');
        Route::post('/{order}/reject', [AdminOrderController::class, 'reject'])->name('reject');
        Route::post('/{order}/ship', [AdminOrderController::class, 'ship'])->name('ship');
        Route::post('/{order}/resend-confirmation', [AdminOrderController::class, 'resendConfirmation'])->name('resendConfirmation');
        Route::patch('/{order}/notes', [AdminOrderController::class, 'updateNotes'])->name('updateNotes');
    });

    // Merch products and stock (no destroy: retire a product by hiding it)
    Route::resource('products', AdminProductController::class)
        ->except(['show', 'destroy'])
        ->names('products');
    Route::patch('/products/{product}/stock', [AdminProductController::class, 'updateStock'])->name('products.updateStock');
    Route::patch('/products/{product}/variant-photos', [AdminProductController::class, 'updateVariantPhotos'])->name('products.updateVariantPhotos');

    // Live tracking: race-day overview, timing console, time corrections and DNFs
    Route::prefix('live')->name('live.')->group(function () {
        Route::get('/{slug?}', [AdminLiveTrackingController::class, 'index'])
            ->whereIn('slug', ['100km', '60km'])->name('index');
        Route::get('/{slug}/timing', [AdminLiveTrackingController::class, 'timing'])
            ->whereIn('slug', ['100km', '60km'])->name('timing');
        Route::put('/{slug}/gun', [AdminLiveTrackingController::class, 'setGun'])
            ->whereIn('slug', ['100km', '60km'])->name('gun');
        Route::delete('/{slug}/race', [AdminLiveTrackingController::class, 'resetRace'])
            ->whereIn('slug', ['100km', '60km'])->name('reset');
        Route::post('/{slug}/passes', [AdminLiveTrackingController::class, 'recordPass'])
            ->whereIn('slug', ['100km', '60km'])->name('passes.store');
        Route::delete('/{slug}/passes/{pass}', [AdminLiveTrackingController::class, 'undoPass'])
            ->whereIn('slug', ['100km', '60km'])->name('passes.destroy');
        Route::get('/{slug}/runners/{bib}', [AdminLiveTrackingController::class, 'runner'])
            ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner');
        Route::put('/{slug}/runners/{bib}', [AdminLiveTrackingController::class, 'update'])
            ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner.update');
        Route::post('/{slug}/runners/{bib}/dnf', [AdminLiveTrackingController::class, 'markDnf'])
            ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner.dnf');
        Route::delete('/{slug}/runners/{bib}/dnf', [AdminLiveTrackingController::class, 'clearDnf'])
            ->whereIn('slug', ['100km', '60km'])->where('bib', '[0-9]+-[0-9]+')->name('runner.dnf.clear');
    });
});

// ----------------------------------------------------------
// Auth Routes (login/logout for admin)
// ----------------------------------------------------------

require __DIR__ . '/auth.php';
