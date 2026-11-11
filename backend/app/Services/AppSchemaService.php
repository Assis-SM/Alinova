<?php

namespace App\Services;

use App\Data\LoginSnapshot;
use App\Data\SessionSnapshot;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The only doorway into the `app` schema's functions.
 *
 * Those functions exist because two questions must be answered before any RLS
 * context can be set: "who owns this e-mail?" (login) and "who owns this token?"
 * (session resolution). Spreading `select … from app.*` across controllers would
 * turn that narrow, audited hole into a habit, so it lives here and only here.
 *
 * Values are always bound. The schema name is an identifier and cannot be
 * bound, so it is read from config and validated against a strict pattern
 * before it is interpolated.
 */
final class AppSchemaService
{
    public function __construct(private readonly string $schema) {}

    /**
     * Resolve a login handle to the row the login path may see.
     */
    public function loginLookup(string $email): ?LoginSnapshot
    {
        $row = $this->connection()->selectOne(
            sprintf('select * from %s.login_lookup(?)', $this->schema()),
            [$email]
        );

        return $row === null ? null : LoginSnapshot::fromRow($row);
    }

    /**
     * Resolve a session cookie's hash to its session row.
     *
     * The argument is the hash, never the token: the plaintext exists only in
     * the client's cookie, so this cannot be used to search for a token.
     */
    public function sessionLookup(string $tokenHash): ?SessionSnapshot
    {
        $row = $this->connection()->selectOne(
            sprintf('select * from %s.session_lookup(?)', $this->schema()),
            [$tokenHash]
        );

        return $row === null ? null : SessionSnapshot::fromRow($row);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('alinova.connections.runtime'));
    }

    private function schema(): string
    {
        $schema = (string) config('alinova.app_schema', 'app');

        // An identifier, not a value: it cannot be bound, so it is validated.
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $schema) !== 1) {
            throw new RuntimeException(
                "Refusing to query an unsafe app schema name [{$schema}]."
            );
        }

        return $schema;
    }
}
