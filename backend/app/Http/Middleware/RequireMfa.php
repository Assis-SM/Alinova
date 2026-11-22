<?php

namespace App\Http\Middleware;

use App\Models\AuthSession;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Withholds privileged surfaces from a session that has not solved its second
 * factor.
 *
 * The check is on the SESSION, not the user (key link in plan 01-04): a user
 * with MFA enabled who signed in on this device but has not yet challenged is
 * unprivileged here, and a user who satisfied MFA on another device gains
 * nothing. That is what makes plan 01-05's step-up meaningful.
 *
 * Consultants are never blocked. RNF-002 forces a second factor on
 * administrators and leaves it optional for everyone else, so this middleware
 * asks the user once whether they are an administrator and otherwise steps
 * aside.
 */
final class RequireMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->attributes->get('auth_user_id');
        $plainToken = (string) $request->attributes->get('auth_token');

        $session = AuthSession::query()
            ->where('token_hash', AuthSession::hashToken($plainToken))
            ->first();

        if ($session === null) {
            return $this->unauthenticated();
        }

        if ($session->mfa_satisfied) {
            return $next($request);
        }

        $user = $userId === null ? null : User::query()->find((int) $userId);

        if ($user === null) {
            return $this->unauthenticated();
        }

        if (! $user->isAdministrator()) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Second factor required.',
            'code' => 'mfa_required',
            // Lets the client send the person to enrolment instead of the
            // challenge screen, which would be unsolvable without a secret.
            'mfa_enrolled' => (bool) $user->mfa_enabled,
        ], 409);
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json([
            'message' => 'Unauthenticated.',
            'code' => 'auth.session.missing',
        ], 401);
    }
}
