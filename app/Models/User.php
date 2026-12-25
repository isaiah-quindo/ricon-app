<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// `role` is left out on purpose: it decides admin access, so it must be set explicitly.
#[Fillable(['name', 'email', 'password'])]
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

    /** Where to send this user after signing in, confirming a password or verifying an email. */
    public function homePath(): string
    {
        return match ($this->role) {
            'admin'     => route('admin.dashboard', absolute: false),
            'volunteer' => route('volunteer.dashboard', absolute: false),
            default     => '/',
        };
    }

    public function volunteerApplications()
    {
        return $this->hasMany(VolunteerApplication::class);
    }

    public function registrations()
    {
        return $this->hasMany(Registration::class);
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
