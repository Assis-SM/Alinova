<?php

namespace App\Http\Controllers;

use App\Models\AuthSession;
use App\Models\BackupCode;
use App\Models\User;
use App\Support\BackupCodes;
use App\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enrolling the second factor.
 *
 * Two rules shape this controller:
 *
 *  1. `mfa_enabled` becomes true in exactly one place — `confirm()` — and only
 *     after a code proves the device holds the secret. Storing a secret is not
 *     enrolment; a secret nobody ever proved is a lockout waiting to happen.
 *  2. The backup codes are returned once and never again. They are stored
 *     hashed, are not readable by any endpoint, and are never mailed (D-14,
 *     D-41) — the only copy is the one the person saves right then.
 */
final class MfaController extends Controller
{
    public function __construct(
        private readonly Totp $totp,
        private readonly BackupCodes $backupCodes,
    ) {}

    public function enrol(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        if ($user === null) {
            return $this->unauthenticated();
        }

        $secret = $this->totp->generateSecret();

        // Pending, not enabled: `mfa_enabled = false` stays until confirm().
        $user->forceFill(['mfa_secret' => $secret, 'mfa_enabled' => false])->save();

        $issuer = (string) config('app.name', 'alinova');

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $this->totp->uri($issuer, $user->email, $secret),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $this->currentUser($request);
        $secret = (string) ($user?->mfa_secret ?? '');

        if ($user === null || $secret === '') {
            return $this->invalidCode();
        }

        $step = $this->totp->verify($secret, $data['code']);

        if ($step === null) {
            return $this->invalidCode();
        }

        $generated = $this->backupCodes->generate();

        $user->forceFill(['mfa_enabled' => true])->save();

        // A re-enrolment replaces the old set; a stale code must not survive.
        BackupCode::query()->where('user_id', $user->getKey())->delete();

        foreach ($generated['hashed'] as $hash) {
            BackupCode::query()->create([
                'user_id' => $user->getKey(),
                'code_hash' => $hash,
            ]);
        }

        // Proving possession IS the first successful challenge: making the user
        // solve a second code seconds later would be theatre, not security.
        $this->markSessionSatisfied($request, $step);

        return response()->json([
            'backup_codes' => $generated['plain'],
        ]);
    }

    public function regenerate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $this->currentUser($request);

        if ($user === null || ! $user->mfa_enabled) {
            return $this->invalidCode();
        }

        if ($this->totp->verify((string) $user->mfa_secret, $data['code']) === null) {
            return $this->invalidCode();
        }

        $generated = $this->backupCodes->generate();

        BackupCode::query()->where('user_id', $user->getKey())->delete();

        foreach ($generated['hashed'] as $hash) {
            BackupCode::query()->create([
                'user_id' => $user->getKey(),
                'code_hash' => $hash,
            ]);
        }

        return response()->json(['backup_codes' => $generated['plain']]);
    }

    private function currentUser(Request $request): ?User
    {
        $userId = $request->attributes->get('auth_user_id');

        return $userId === null ? null : User::query()->find((int) $userId);
    }

    private function markSessionSatisfied(Request $request, int $step): void
    {
        $token = (string) $request->attributes->get('auth_token');

        AuthSession::query()
            ->where('token_hash', AuthSession::hashToken($token))
            ->update([
                'mfa_satisfied' => true,
                'mfa_last_step' => $step,
                'mfa_failed_attempts' => 0,
                'mfa_locked_until' => null,
            ]);
    }

    private function invalidCode(): JsonResponse
    {
        return response()->json([
            'message' => 'Invalid code.',
            'code' => 'auth.mfa.error_invalid',
        ], 401);
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json([
            'message' => 'Unauthenticated.',
            'code' => 'auth.session.missing',
        ], 401);
    }
}
