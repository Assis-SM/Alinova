<?php

namespace App\Support;

use App\Models\Membership;
use Illuminate\Support\Collection;

/**
 * The switcher's payload, defined once.
 *
 * Both `GET /api/v1/memberships` and `GET /api/v1/me` return this shape, and a
 * third caller (plan 01-05's admin console) will too. Keeping the ordering and
 * the field list here means the switcher cannot receive two different ideas of
 * what a membership looks like.
 *
 * Ordering is by tenant name ascending: a list that reshuffles between
 * requests makes the search feel broken (RF-001 ordering).
 */
final class MembershipList
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function forUser(int $userId): Collection
    {
        return Membership::query()
            ->where('memberships.user_id', $userId)
            // Only an ACCEPTED membership grants access; an invitation is a
            // pending offer and must not appear in the switcher (plan 01-06
            // owns the transition). Tenant status is a separate axis —
            // suspension is the consultancy lifecycle's job, not this list's.
            ->where('memberships.status', 'active')
            ->join('tenants', 'tenants.id', '=', 'memberships.tenant_id')
            ->leftJoin('styles', 'styles.id', '=', 'tenants.style_id')
            ->leftJoin('roles', 'roles.id', '=', 'memberships.role_id')
            ->orderBy('tenants.name')
            ->get([
                'memberships.id',
                'memberships.tenant_id',
                'memberships.technical_responsible',
                'tenants.name as tenant_name',
                'tenants.slug as tenant_slug',
                'styles.label as tenant_label',
                'roles.name as role_name',
            ])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'tenant_id' => (int) $row->tenant_id,
                'tenant_name' => (string) $row->tenant_name,
                'tenant_slug' => (string) $row->tenant_slug,
                'tenant_label' => $row->tenant_label === null ? null : (string) $row->tenant_label,
                'role' => $row->role_name === null ? null : (string) $row->role_name,
                'technical_responsible' => (bool) $row->technical_responsible,
            ])
            ->values();
    }
}
