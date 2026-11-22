<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * RFC 6238 TOTP, HMAC-SHA1, 30-second step, 6 digits.
 *
 * One implementation for both halves of the feature: `confirm()` verifies the
 * code that proves the enrolment, and the challenge verifies the code that
 * satisfies it. Two implementations would drift — one window wider than the
 * other is exactly how a "the code doesn't work" bug is born.
 *
 * The drift window is ±1 step (90 seconds of tolerance), which absorbs clock
 * skew without widening the replay surface beyond what `mfa_last_step` closes.
 */
final class Totp
{
    private const DIGITS = 6;

    private const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 bits, as RFC 4226 recommends for HMAC-SHA1 secrets. */
    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    /**
     * The `otpauth://` URI an authenticator app reads from a QR code.
     */
    public function uri(string $issuer, string $account, string $secret): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($account),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD,
        );
    }

    /**
     * The step a timestamp falls in. Exposed because replay protection is
     * expressed in steps, not seconds.
     */
    public function stepFor(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? time(), self::PERIOD);
    }

    /**
     * The code for a given step. Public so tests can mint a valid code the same
     * way an authenticator app would.
     */
    public function codeAt(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);

        // 64-bit big-endian counter, per RFC 4226 §5.2.
        $binary = pack('J', $step);
        $hash = hash_hmac('sha1', $binary, $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $part = substr($hash, $offset, 4);
        $value = unpack('N', $part)[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a code, returning the step it matched — or null.
     *
     * Returning the step is what makes single-use enforcement possible: the
     * caller records it and refuses anything at or below it next time.
     */
    public function verify(string $secret, string $code, int $window = 1): ?int
    {
        if (preg_match('/^[0-9]{6}$/', $code) !== 1) {
            return null;
        }

        $current = $this->stepFor();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $current + $offset;

            if (hash_equals($this->codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    private function base32Encode(string $data): string
    {
        $bits = '';

        foreach (str_split($data) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';

        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $encoded;
    }

    private function base32Decode(string $encoded): string
    {
        $bits = '';

        foreach (str_split(strtoupper($encoded)) as $character) {
            $index = strpos(self::ALPHABET, $character);

            if ($index === false) {
                throw new InvalidArgumentException('The TOTP secret is not valid base32.');
            }

            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $decoded .= chr(bindec($byte));
            }
        }

        return $decoded;
    }
}
