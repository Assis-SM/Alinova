import type { ReactNode } from "react";

import { AppShell } from "@/components/shell/app-shell";
import { redirect } from "@/i18n/navigation";
import { getSession } from "@/lib/session";

type AppGroupLayoutProps = {
  children: ReactNode;
  params: Promise<{ locale: string }>;
};

/**
 * The authenticated area's shell, shared by BOTH authenticated route trees:
 * `/painel` and `/c/[tenantSlug]/painel`. They live in one `(app)` route group
 * precisely so this file wraps them — a layout at `painel/layout.tsx` would
 * leave the tenant URL without a shell, which is exactly the bug this structure
 * was changed to fix.
 */
export default async function AppGroupLayout({ children, params }: AppGroupLayoutProps) {
  const { locale } = await params;
  const session = await getSession();

  if (session === null) {
    redirect({ href: "/entrar", locale });
    return null;
  }

  // A session that still owes a second factor must not render the shell: the
  // API would answer 409 for every privileged call and the person would see a
  // broken dashboard instead of the challenge (D-15).
  if (session.mfaRequired) {
    redirect({ href: "/mfa", locale });
    return null;
  }

  return (
    <AppShell user={session.user} activeTenantId={session.activeTenantId}>
      {children}
    </AppShell>
  );
}
