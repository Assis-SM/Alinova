<?php

namespace App\Support;

use App\Services\RlsContext;
use Closure;

/**
 * The tenant context of the current request, in one place.
 *
 * `RlsContext` remains the only class that talks to `set_config`: it opens the
 * transaction and sets the transaction-local GUCs. This class adds what a
 * request needs on top of that — what the context currently *is* — so the
 * middleware, the controllers and the models can ask "which tenant am I in"
 * without re-reading the session or the cookie.
 *
 * One owner for the GUC, one owner for "who am I", and no controller ever
 * writes a GUC itself (key link in plan 01-03).
 */
final class TenantContext
{
    private ?int $tenantId = null;

    private ?int $userId = null;

    public function __construct(private readonly RlsContext $rls) {}

    public function current(): ?int
    {
        return $this->tenantId;
    }

    public function user(): ?int
    {
        return $this->userId;
    }

    /**
     * Run the callback inside a transaction that claims this tenant and user.
     *
     * A null tenant is legal and means "signed in, no tenant selected yet" —
     * the login path's state — which the policies fail closed on: nothing
     * tenant-scoped is visible until a tenant is chosen.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(?int $tenantId, ?int $userId, Closure $callback): mixed
    {
        $previousTenant = $this->tenantId;
        $previousUser = $this->userId;

        $this->tenantId = $tenantId;
        $this->userId = $userId;

        try {
            return $this->rls->as($userId, $tenantId, $callback);
        } finally {
            // Restore rather than null: a nested run must not erase the outer
            // context when it returns.
            $this->tenantId = $previousTenant;
            $this->userId = $previousUser;
        }
    }

    /**
     * Drop the in-process values. Used at the end of a request (and by tests)
     * so a long-lived worker cannot answer with a stale tenant.
     */
    public function forget(): void
    {
        $this->tenantId = null;
        $this->userId = null;
    }
}
