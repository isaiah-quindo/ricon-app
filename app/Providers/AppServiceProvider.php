<?php

namespace App\Providers;

use App\Models\VolunteerApplication;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Applications sent before accounts existed join the account once its email is proven.
        Event::listen(function (Verified $event) {
            VolunteerApplication::whereNull('user_id')
                ->whereRaw('lower(email) = ?', [strtolower($event->user->email)])
                ->update(['user_id' => $event->user->id]);
        });

        VerifyEmail::toMailUsing(function ($user, string $url) {
            $data = [
                'user'        => $user,
                'url'         => $url,
                'isVolunteer' => $user->role === 'volunteer',
                'minutes'     => config('auth.verification.expire', 60),
            ];

            return (new MailMessage)
                ->subject('Verify your email for RiCON')
                ->view(['emails.volunteer.verify', 'emails.volunteer.verify_text'], $data);
        });
    }
}
