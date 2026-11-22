import { cookies } from "next/headers";
import { ApiError, apiFetch, type AuthUser } from "./api";

/**
 * Server-side session resolution.
 *
 * The cookie is read with `cookies()` inside a server component and forwarded
 * to the API as a header; its value never enters the client bundle and no code
 * here touches `document.cookie`.
 *
 * Only the session cookie is forwarded — not every cookie this origin holds —
 * so Next's own cookies are never sent to the backend.
 */
const SESSION_COOKIE = process.env.ALINOVA_SESSION_COOKIE ?? "alinova_session";

export type Session = {
  user: AuthUser;
  /** The session's active consultancy, which the URL segment must agree with. */
  activeTenantId: number | null;
  /**
   * True while this session still owes a second factor. The shell redirects to
   * /mfa instead of rendering, and the API answers 409 for privileged routes.
   */
  mfaRequired: boolean;
  /** Whether the user has a secret enrolled already: enrolment vs challenge. */
  mfaEnrolled: boolean;
};

type MeResponse = {
  user: AuthUser;
  active_tenant_id: number | null;
  mfa_required: boolean;
  mfa_enrolled: boolean;
};

export async function getSession(): Promise<Session | null> {
  const cookieStore = await cookies();
  const sessionCookie = cookieStore.get(SESSION_COOKIE);

  if (!sessionCookie?.value) {
    return null;
  }

  try {
    const body = await apiFetch<MeResponse>("/api/v1/me", {
      headers: {
        cookie: `${SESSION_COOKIE}=${sessionCookie.value}`,
      },
      // A session read is per-request by definition.
      cache: "no-store",
    });

    return {
      user: body.user,
      activeTenantId: body.active_tenant_id ?? null,
      mfaRequired: body.mfa_required === true,
      mfaEnrolled: body.mfa_enrolled === true,
    };
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      return null;
    }
    // A 5xx is not "signed out" — swallowing it would send the user to the
    // login screen and hide a backend outage.
    throw error;
  }
}
