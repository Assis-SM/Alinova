<?php

namespace App\Services;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * The RLS context, in one place.
 *
 * Every policy keys on `app.current_user_id()` / `app.current_tenant_id()`,
 * which read GUCs. Those GUCs must be set per transaction and must never
 * outlive it: `set_config(..., true)` makes them transaction-local, so a
 * connection returned to the pool carries no context into the next request.
 * That is the property Phase 2's isolation suite will try to break.
 *
 * Nothing outside this class should call `set_config`.
 */
final class RlsContext
{
    /**
     * Run the callback inside a transaction that claims $userId.
     *
     * A null user means "no authenticated context": the callback runs with the
     * GUCs unset, which is the pre-authentication path the policies fail closed
     * on.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function asUser(?int $userId, Closure $callback): mixed
    {
        return $this->as($userId, null, $callback);
    }

    /**
     * Run the callback inside a transaction that claims a user and a tenant.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function as(?int $userId, ?int $tenantId, Closure $callback): mixed
    {
        return $this->connection()->transaction(function () use ($userId, $tenantId, $callback) {
            if ($userId !== null) {
                $this->connection()->select(
                    "select set_config('app.user_id', ?, true)",
                    [(string) $userId]
                );
            }

            if ($tenantId !== null) {
                $this->connection()->select(
                    "select set_config('app.tenant_id', ?, true)",
                    [(string) $tenantId]
                );
            }

            return $callback();
        });
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('alinova.connections.runtime'));
    }
}
