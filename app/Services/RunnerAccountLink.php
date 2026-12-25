<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The emailed link that lets a runner create their account. Opening it proves the email is theirs.
 *
 * The key is encrypted and signed by Laravel, so it can't be edited or made up.
 */
class RunnerAccountLink
{
    public const DAYS = 7;

    private const PURPOSE = 'runner-account';

    /** @return array{label: string, url: string, isNew: bool} The button for an email to this address. */
    public static function button(string $email): array
    {
        return self::hasAccount(self::user($email))
            ? ['label' => 'Go to My Dashboard', 'url' => route('dashboard'), 'isNew' => false]
            : ['label' => 'Create My Account', 'url' => self::url($email), 'isNew' => true];
    }

    public static function url(string $email): string
    {
        return route('runner.account.create', ['key' => Crypt::encryptString(json_encode([
            'for'   => self::PURPOSE,
            'email' => strtolower(trim($email)),
            'until' => now()->addDays(self::DAYS)->timestamp,
        ]))]);
    }

    /** @return array{email: string, expired: bool}|null Null when the key isn't one of ours. */
    public static function read(mixed $key): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString(is_string($key) ? $key : ''), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ($data['for'] ?? null) !== self::PURPOSE) {
            return null;
        }

        return ['email' => $data['email'], 'expired' => CarbonImmutable::createFromTimestamp($data['until'])->isPast()];
    }

    public static function user(string $email): ?User
    {
        return User::whereRaw('lower(email) = ?', [strtolower(trim($email))])->first();
    }

    /** These people log in instead. An emailed link must never change the password of an account in use, or an admin's. */
    public static function hasAccount(?User $user): bool
    {
        return $user && ($user->hasVerifiedEmail() || $user->role === 'admin');
    }
}
