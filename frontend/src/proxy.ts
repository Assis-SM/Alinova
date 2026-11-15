import createMiddleware from "next-intl/middleware";
import type { NextRequest } from "next/server";
import { routing } from "@/i18n/routing";

/**
 * Next.js 16 renamed Middleware to Proxy: the file is `proxy.ts` and the export
 * is `proxy`. next-intl 4 still ships a middleware factory, so we wrap it rather
 * than using the deprecated `middleware.ts` convention.
 *
 * This handles locale routing only. It never authorizes: authorization happens
 * in the backend and again in the server components that read the session.
 */
const handleI18nRouting = createMiddleware(routing);

export function proxy(request: NextRequest) {
  return handleI18nRouting(request);
}

export const config = {
  // Everything except API routes, Next internals and files with an extension.
  matcher: ["/((?!api|_next|_vercel|.*\\..*).*)"],
};
