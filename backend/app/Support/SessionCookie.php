<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * The session cookie, built in one place.
 *
 * Two flows issue a session — login and tenant switch — and a cookie that
 * disagreed about its name, path or `SameSite` between them would fail in a way
 * that looks like the browser ignoring a valid session. The attributes come
 * from configuration so the platform console (plan 01-05) can issue a
 * path-scoped cookie without copying this logic.
 */
final class SessionCookie
{
    public static function make(string $plainToken, ?string $path = null, ?string $name = null): Cookie
    {
        return cookie(
            name: $name ?? (string) config('alinova.session.cookie', 'alinova_session'),
            value: $plainToken,
            minutes: (int) config('alinova.session.lifetime_hours', 8) * 60,
            path: $path ?? '/',
            domain: null,
            secure: ! app()->environment('local'),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }
}
