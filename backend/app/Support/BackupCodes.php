<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ten single-use recovery codes (D-14).
 *
 * The plaintext is returned exactly once, at generation, and never stored: only
 * a hash of each code is persisted. They are never e-mailed and never shown
 * again — the enrolment screen is the only place they exist (D-41).
 *
 * Each code is a high-entropy random string, not a memorable phrase: a backup
 * code is a password, and it is typed under stress.
 */
final class BackupCodes
{
    public function __construct(private readonly int $count = 10) {}

    /**
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public function generate(): array
    {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $this->count; $i++) {
            // Two groups of five, so a human can read one aloud. The hash is of
            // the NORMALISED form, because that is what a person's typing is
            // reduced to before comparison.
            $code = strtoupper(Str::random(5)).'-'.strtoupper(Str::random(5));

            $plain[] = $code;
            $hashed[] = Hash::make($this->normalise($code));
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * A submitted code is compared case-insensitively and without the dash's
     * exact spelling mattering, because a person typing from paper will drop it.
     */
    public function normalise(string $code): string
    {
        $compact = preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '';

        return strtoupper($compact);
    }
}
