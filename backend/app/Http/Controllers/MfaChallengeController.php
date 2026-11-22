<?php

namespace App\Http\Controllers;

use App\Models\AuthSession;
use App\Models\BackupCode;
use App\Models\User;
use App\Support\BackupCodes;
use App\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Solving the second factor for this session.
 *
 * Three properties, each with its own mechanism:
 *
 *  - **Single use per step.** A TOTP code is bound to a 30-second step, and the
 *    step that succeeded is recorded on the session. Presenting the same six
 *    digits again — even inside the acceptance window — matches a step at or
 *    below the recorded one and is refused (RF-001 idempotency).
 *  - **Backup codes are spent, not checked.** The first matching unused row is
 *    marked `used_at` before the response, so a second presentation of the same
 *    code finds nothing to match.
 *  - **Bounded guessing.** Five wrong attempts lock the session for 15 minutes.
 *    Six digits are only a million possibilities; without a lock this endpoint
 *    would be a slow but viable oracle.
 */
final class MfaChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    public function __construct(
        private readonly Totp $totp,
        private readonly BackupCodes $backupCodes,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string'],
            'backup_code' => ['nullable', 'string'],
        ]);

        $session = $this->session($request);

        if ($session === null) {
            return $this->unauthenticated();
        }

        if ($session->mfa_locked_until !== null && $session->mfa_locked_until->isFuture()) {
            return response()->json([
                'message' => 'Too many attempts.',
                'code' => 'auth.mfa.error_locked',
            ], 429);
        }

        $user = $this->user($request);

        if ($user === null || ! $user->mfa_enabled || (string) $user->mfa_secret === '') {
            // Nothing to challenge: this session has no enrolled factor. A
            // client that got here should be sent to enrolment.
            return $this->invalid();
        }

        if (isset($data['code']) && $data['code'] !== '') {
            return $this->challengeWithTotp($session, $user, (string) $data['code']);
        }

        if (isset($data['backup_code']) && $data['backup_code'] !== '') {
            return $this->challengeWithBackupCode($session, $user, (string) $data['backup_code']);
        }

        return $this->invalid();
    }

    private function challengeWithTotp(AuthSession $session, User $user, string $code): JsonResponse
    {
        $step = $this->totp->verify((string) $user->mfa_secret, $code);

        if ($step === null) {
            return $this->fail($session);
        }

        // Replay: the same code, or an older one, cannot re-satisfy the session.
        $lastStep = $session->mfa_last_step;

        if ($lastStep !== null && $step <= (int) $lastStep) {
            return $this->fail($session);
        }

        $session->forceFill([
            'mfa_satisfied' => true,
            'mfa_last_step' => $step,
            'mfa_failed_attempts' => 0,
            'mfa_locked_until' => null,
        ])->save();

        return response()->json(['mfa_satisfied' => true, 'method' => 'totp']);
    }

    private function challengeWithBackupCode(AuthSession $session, User $user, string $code): JsonResponse
    {
        $normalised = $this->backupCodes->normalise($code);

        $candidates = BackupCode::query()
            ->where('user_id', $user->getKey())
            ->whereNull('used_at')
            ->get();

        foreach ($candidates as $candidate) {
            if (! Hash::check($normalised, (string) $candidate->code_hash)) {
                continue;
            }

            // Spend it before responding: a second presentation must find
            // nothing, even if it arrives in the same second.
            $candidate->forceFill(['used_at' => now()])->save();

            $session->forceFill([
                'mfa_satisfied' => true,
                'mfa_failed_attempts' => 0,
                'mfa_locked_until' => null,
            ])->save();

            return response()->json(['mfa_satisfied' => true, 'method' => 'backup_code']);
        }

        return $this->fail($session);
    }

    private function fail(AuthSession $session): JsonResponse
    {
        $attempts = (int) $session->mfa_failed_attempts + 1;

        $session->forceFill([
            'mfa_failed_attempts' => $attempts,
            'mfa_locked_until' => $attempts >= self::MAX_ATTEMPTS
                ? now()->addMinutes(self::LOCK_MINUTES)
                : null,
        ])->save();

        if ($attempts >= self::MAX_ATTEMPTS) {
            return response()->json([
                'message' => 'Too many attempts.',
                'code' => 'auth.mfa.error_locked',
            ], 429);
        }

        return $this->invalid();
    }

    private function session(Request $request): ?AuthSession
    {
        $token = (string) $request->attributes->get('auth_token');

        return AuthSession::query()
            ->where('token_hash', AuthSession::hashToken($token))
            ->first();
    }

    private function user(Request $request): ?User
    {
        $userId = $request->attributes->get('auth_user_id');

        return $userId === null ? null : User::query()->find((int) $userId);
    }

    private function invalid(): JsonResponse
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
