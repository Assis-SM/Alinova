<?php

namespace App\Http\Controllers;

use App\Support\MembershipList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The list the switcher renders.
 *
 * Rows are whatever RLS permits plus the explicit user filter, so a user who
 * asks for a membership they do not hold gets an empty list rather than a 403
 * with detail (T-01-14: no enumeration oracle).
 */
final class MembershipController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->attributes->get('auth_user_id');

        return response()->json([
            'memberships' => MembershipList::forUser($userId),
            'active_tenant_id' => $request->attributes->get('auth_tenant_id'),
        ]);
    }
}
