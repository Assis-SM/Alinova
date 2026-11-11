<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A request-journal row.
 *
 * This is NOT the hash-chained tamper-evident trail of RF-036/ADR-012 — that is
 * Phase 4 work. This table records what the application served, and Phase 1 is
 * where it starts being written per D-34.
 *
 * `tenant_id`, `company_id` and `user_id` are nullable so queued or
 * pre-authentication events (a login attempt) can be recorded at all; the
 * `audits_insert` policy confines the anonymous branch to a row where all
 * three are null, so a row cannot be parked under another tenant.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $company_id
 * @property int|null $user_id
 * @property string $page
 * @property string $action
 * @property array<string, mixed>|null $request
 * @property array<string, mixed>|null $response
 * @property string $error
 */
class Audit extends Model
{
    protected $table = 'audits';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'company_id' => 'integer',
            'user_id' => 'integer',
            'request' => 'array',
            'response' => 'array',
        ];
    }

    /**
     * Append one row without reading it back.
     *
     * Eloquent's `create()` issues INSERT ... RETURNING, and a RETURNING clause
     * is checked against the SELECT policy. The journal is written blind — the
     * writer has no business reading the row it just appended, and a
     * tenant-scoped SELECT policy is the wrong shape to grant that.
     *
     * The jsonb columns are encoded here because bypassing the model's casts
     * means bypassing its JSON handling too.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function record(array $attributes): void
    {
        $now = now();

        $attributes['created_at'] ??= $now;
        $attributes['updated_at'] ??= $now;

        foreach (['request', 'response'] as $column) {
            if (isset($attributes[$column]) && ! is_string($attributes[$column])) {
                $attributes[$column] = json_encode(
                    $attributes[$column],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }
        }

        static::query()->insert($attributes);
    }
}
