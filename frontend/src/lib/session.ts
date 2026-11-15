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

export async function getCurrentUser(): Promise<AuthUser | null> {
  const cookieStore = await cookies();
  const sessionCookie = cookieStore.get(SESSION_COOKIE);

  if (!sessionCookie?.value) {
    return null;
  }

  try {
    const { user } = await apiFetch<{ user: AuthUser }>("/api/v1/me", {
      headers: {
        cookie: `${SESSION_COOKIE}=${sessionCookie.value}`,
      },
      // A session read is per-request by definition.
      cache: "no-store",
    });

    return user;
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      return null;
    }
    // A 5xx is not "signed out" — swallowing it would send the user to the
    // login screen and hide a backend outage.
    throw error;
  }
}
