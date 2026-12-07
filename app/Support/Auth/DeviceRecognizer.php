<?php

namespace App\Support\Auth;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Recognizes a login's device thanks to a random token stored in a
 * cookie (encrypted by EncryptCookies, HttpOnly, 400 days). The database only keeps
 * the SHA-256 fingerprint of the token: a leak of the table does not allow
 * impersonating a known device.
 */
class DeviceRecognizer
{
    public const COOKIE = 'folio_device';

    /** Cookie lifetime, in minutes (400 days, maximum accepted by browsers). */
    public const COOKIE_MINUTES = 400 * 24 * 60;

    /**
     * Records the login and indicates whether the device was unknown for this user.
     */
    public function register(User $user, Request $request): bool
    {
        $token = $request->cookie(self::COOKIE);

        if (is_string($token) && $token !== '') {
            $device = $user->devices()->where('token_hash', hash('sha256', $token))->first();

            if ($device instanceof UserDevice) {
                $device->forceFill(['ip_address' => $request->ip(), 'last_used_at' => now()])->save();

                return false;
            }
        }

        $token = Str::random(64);

        $user->devices()->create([
            'token_hash' => hash('sha256', $token),
            'label' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
        ]);

        Cookie::queue(Cookie::make(
            name: self::COOKIE,
            value: $token,
            minutes: self::COOKIE_MINUTES,
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));

        return true;
    }
}
