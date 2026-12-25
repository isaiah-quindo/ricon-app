<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// `role` is left out on purpose: it decides admin access, so it must be set explicitly.
#[Fillable(['name', 'first_name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** For every form that creates an account. Short enough that both fit in `name`. */
    public const NAME_RULES = [
        'first_name' => ['required', 'string', 'max:100'],
        'last_name'  => ['required', 'string', 'max:100'],
    ];

    /** `name` is the full name shown everywhere. It follows the first and last names. */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty(['first_name', 'last_name']) && $user->first_name) {
                $user->name = trim("{$user->first_name} {$user->last_name}");
            }
        });
    }

    /** Where to send this user after signing in, confirming a password or verifying an email. */
    public function homePath(): string
    {
        return route($this->role === 'admin' ? 'admin.dashboard' : 'dashboard', absolute: false);
    }

    public function volunteerApplications()
    {
        return $this->hasMany(VolunteerApplication::class);
    }

    /**
     * Race entries under this email. There's no link column, so an email an admin corrects moves the entry
     * to the right account. Only show these once the email is verified.
     */
    public function raceEntries(): Builder
    {
        return Registration::forEmail($this->email);
    }

    /** Groups this person booked, whether or not they're running. */
    public function organizedGroups(): Builder
    {
        return RegistrationGroup::groups()->forOrganizer($this->email);
    }

    /** Ends every session and "remember me" login, for when an account changes hands or its password is reset. */
    public function logOutEverywhere(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $this->id)->delete();
        }
    }

    /**
     * Backgrounds for initials, all readable with white text. People keep their color for good,
     * so don't reorder, add or remove any: that would change everyone's.
     */
    public const AVATAR_COLORS = [
        '#c2410c', '#1d4ed8', '#15803d', '#be185d', '#475569',
        '#7e22ce', '#0f766e', '#b91c1c', '#0369a1', '#854d0e',
        '#5b5bd6', '#365314', '#a21caf', '#1f2937', '#7f1d1d',
        '#164e63', '#6b21a8', '#a16207', '#4a044e', '#1e3a8a',
    ];

    /** Rotates with each new account. Account ids never change, so neither does this. */
    public function avatarColor(): string
    {
        return self::AVATAR_COLORS[($this->id - 1) % count(self::AVATAR_COLORS)];
    }

    /** Their photo, or null to show initials. Changes with each new photo. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('volunteer.photo.show', [$this, 'v' => substr(md5($this->avatar_path), 0, 8)], absolute: false) : null;
    }

    /** "Carla Dela Cruz" => "CC", for an avatar without a photo. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY);
        $words = count($words) > 1 ? [$words[0], end($words)] : $words;

        return mb_strtoupper(implode('', array_map(fn ($word) => mb_substr($word, 0, 1), $words)));
    }
}
