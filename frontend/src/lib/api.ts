/**
 * The only module allowed to call the API.
 *
 * The backend's error envelope is `{ message, code, correlation_id }`, where
 * `code` is a catalogue key — never a human sentence. Rendering it is the
 * caller's job, through the pt-BR catalogue, so error copy stays translatable
 * and no response text leaks into the UI.
 */

export type Membership = {
  id: number;
  tenant_id: number;
  tenant_name: string;
  tenant_slug: string;
  tenant_label: string | null;
  role: string | null;
  technical_responsible: boolean;
};

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  last_login_at: string | null;
  memberships: Membership[];
};

export type LoginResponse = {
  user: AuthUser;
  expires_at: string;
  /** RNF-002: an administrator owes a second factor before any tenant data. */
  mfa: {
    required: boolean;
    enrolled: boolean;
  };
};

export class ApiError extends Error {
  readonly status: number;
  readonly code: string | null;
  readonly correlationId: string | null;

  constructor(
    status: number,
    code: string | null,
    correlationId: string | null,
    message: string,
  ) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.correlationId = correlationId;
  }
}

const BASE_URL = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

type ApiFetchOptions = RequestInit & { correlationId?: string };

async function toApiError(response: Response): Promise<ApiError> {
  let code: string | null = null;
  let correlationId: string | null = null;
  let message = response.statusText || `HTTP ${response.status}`;

  try {
    const body = (await response.json()) as {
      message?: unknown;
      code?: unknown;
      correlation_id?: unknown;
    };
    if (typeof body.message === "string") message = body.message;
    if (typeof body.code === "string") code = body.code;
    if (typeof body.correlation_id === "string") correlationId = body.correlation_id;
  } catch {
    // A non-JSON failure (proxy error, HTML error page) keeps the status text.
  }

  return new ApiError(response.status, code, correlationId, message);
}

/**
 * Reads the CSRF cookie. It is the only cookie this code reads: the session
 * cookie is httpOnly and never reaches JavaScript. The name is a literal so no
 * pattern is built from a variable.
 */
function readCsrfCookie(): string | null {
  if (typeof document === "undefined") {
    return null;
  }

  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
  const value = match?.[1];

  return value ? decodeURIComponent(value) : null;
}

/**
 * Sanctum treats this origin as stateful (the session is a cookie), so every
 * mutating request must carry the double-submit token: the browser holds it in
 * `XSRF-TOKEN` and echoes it in `X-XSRF-TOKEN`. It is primed once by
 * `GET /sanctum/csrf-cookie`.
 *
 * Without this, a login from the browser is rejected with 419 — the server-side
 * curl flow works and the browser flow does not, which is exactly the kind of
 * seam this phase exists to prove.
 */
async function csrfToken(): Promise<string | null> {
  const existing = readCsrfCookie();
  if (existing) {
    return existing;
  }

  await fetch(new URL("/sanctum/csrf-cookie", BASE_URL), {
    credentials: "include",
  });

  return readCsrfCookie();
}

export async function apiFetch<T>(path: string, init: ApiFetchOptions = {}): Promise<T> {
  const { correlationId, ...requestInit } = init;
  const headers = new Headers(requestInit.headers);

  headers.set("Accept", "application/json");
  if (requestInit.body !== undefined && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }
  if (!headers.has("X-Correlation-Id")) {
    headers.set("X-Correlation-Id", correlationId ?? crypto.randomUUID());
  }

  const method = (requestInit.method ?? "GET").toUpperCase();
  if (!SAFE_METHODS.has(method) && !headers.has("X-XSRF-TOKEN")) {
    const token = await csrfToken();
    if (token) {
      headers.set("X-XSRF-TOKEN", token);
    }
  }

  const response = await fetch(new URL(path, BASE_URL), {
    ...requestInit,
    headers,
    // The session is an httpOnly cookie; the browser must attach it.
    credentials: "include",
  });

  if (!response.ok) {
    throw await toApiError(response);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  return (await response.json()) as T;
}
