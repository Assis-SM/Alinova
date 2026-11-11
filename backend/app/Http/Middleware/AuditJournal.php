<?php

namespace App\Http\Middleware;

use App\Models\Audit;
use App\Services\RlsContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Per-request journal (D-34). It is the single writer into `audits`.
 *
 * This is a request journal, NOT the hash-chained tamper-evident trail of
 * RF-036/ADR-012 — that is Phase 4, and the two must never be conflated.
 *
 * The subject of a row arrives on the request, set by whichever controller
 * resolved it:
 *
 *   audit_user_id      the authenticated identity          (login, /me)
 *   audit_tenant_id    the active consultancy              (plan 01-03)
 *   audit_company_id   the establishment in scope          (plan 01-05+)
 *
 * Each is optional and stays null when unknown. Pre-authentication requests
 * (a failed login) legitimately have none of the three, which is why the
 * columns are nullable and the `audits_insert` policy has an explicitly
 * anonymous branch.
 *
 * Journaling must never take the request down: a failed insert is reported,
 * not thrown, because losing a response to a bookkeeping error would be worse
 * than losing the row — and the report is the signal that it happened.
 */
final class AuditJournal
{
    /**
     * Never persisted. Matched case-insensitively at every depth, because a
     * nested payload can hide the same key.
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'cookie',
        'authorization',
    ];

    private const MAX_STRING = 2000;

    public function __construct(private readonly RlsContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $this->correlationId($request);
        $request->attributes->set('correlation_id', $correlationId);

        try {
            $response = $next($request);

            $this->record($request, $response, $correlationId, null);

            return $response;
        } catch (Throwable $error) {
            // The response never existed; the journal still records the attempt
            // before the exception continues to the exception handler.
            $this->record($request, null, $correlationId, $error);

            throw $error;
        }
    }

    /**
     * X-Correlation-Id when the caller supplied one, otherwise a fresh UUID.
     * Echoing the caller's value is what lets one id join browser, API, and
     * database logs (D-36).
     */
    private function correlationId(Request $request): string
    {
        $header = $request->header('X-Correlation-Id');

        return is_string($header) && trim($header) !== ''
            ? trim($header)
            : (string) Str::uuid();
    }

    private function record(
        Request $request,
        ?Response $response,
        string $correlationId,
        ?Throwable $error,
    ): void {
        // Read from the request, not from parameters: a controller that knows
        // the subject sets it there, and everything else simply has nothing.
        $userId = $request->attributes->get('audit_user_id');
        $tenantId = $request->attributes->get('audit_tenant_id');
        $companyId = $request->attributes->get('audit_company_id');

        $payload = [
            'tenant_id' => is_int($tenantId) ? $tenantId : null,
            'company_id' => is_int($companyId) ? $companyId : null,
            'user_id' => is_int($userId) ? $userId : null,
            'page' => $request->route()?->getName() ?? $request->path(),
            'action' => $request->method(),
            'request' => $this->requestPayload($request, $correlationId),
            'response' => $this->responsePayload($response),
            'error' => $error === null ? '' : Str::limit($error->getMessage(), self::MAX_STRING, ''),
        ];

        try {
            $this->context->asUser($payload['user_id'], function () use ($payload) {
                Audit::record($payload);
            });
        } catch (Throwable $writeFailure) {
            report($writeFailure);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(Request $request, string $correlationId): array
    {
        return [
            'correlation_id' => $correlationId,
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $this->redact($request->query()),
            'body' => $this->redact($this->omitCredentials($request->all())),
        ];
    }

    /**
     * @return array<string, mixed>|string|null
     */
    private function responsePayload(?Response $response): array|string|null
    {
        if ($response === null) {
            return null;
        }

        $payload = [
            'status' => $response->getStatusCode(),
        ];

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return $payload;
        }

        $decoded = json_decode($content, true);

        $payload['body'] = is_array($decoded)
            ? $this->redact($decoded)
            : Str::limit($content, self::MAX_STRING, '');

        return $payload;
    }

    /**
     * The login body carries the password under `password`; validation echoes
     * it back under `password_confirmation`. Both are dropped before redaction
     * so the journal cannot even record that a field was present.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function omitCredentials(array $body): array
    {
        unset($body['password'], $body['password_confirmation']);

        return $body;
    }

    private function redact(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_string($value)
                ? Str::limit($value, self::MAX_STRING, '')
                : $value;
        }

        $clean = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            $clean[$key] = $this->redact($item);
        }

        return $clean;
    }
}
