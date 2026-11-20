import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";

import { AccountCard } from "@/components/dashboard/account-card";
import { redirect } from "@/i18n/navigation";
import { getSession } from "@/lib/session";

type TenantPainelProps = {
  params: Promise<{ locale: string; tenantSlug: string }>;
};

/**
 * The tenant-carrying URL (D-22).
 *
 * The slug is attacker-controlled text, so it only ever *selects* among the
 * memberships the session already holds — it can never grant one (T-01-12).
 * An unknown slug is a 404 rather than a hint that a consultancy exists.
 *
 * A slug that names a membership but not the session's active tenant means the
 * URL and the session disagree. The session wins: we redirect to the default
 * entry, which resolves to the active tenant, instead of rendering a tenant the
 * session does not claim.
 */
export default async function TenantPainelPage({ params }: TenantPainelProps) {
  const { locale, tenantSlug } = await params;
  const session = await getSession();

  if (session === null) {
    redirect({ href: "/entrar", locale });
    return null;
  }

  const membership = session.user.memberships.find(
    (m) => m.tenant_slug === tenantSlug,
  );

  if (membership === undefined) {
    notFound();
  }

  if (
    session.activeTenantId !== null &&
    session.activeTenantId !== membership.tenant_id
  ) {
    redirect({ href: "/painel", locale });
    return null;
  }

  const t = await getTranslations("dashboard");

  return (
    <>
      <header className="flex flex-col gap-xs">
        <h1 className="font-display text-display leading-display font-semibold tracking-display text-text">
          {t("title")}
        </h1>
        <p className="text-body-compact leading-compact text-text-muted">
          {t("greeting", { name: session.user.name })}
        </p>
      </header>

      <AccountCard user={session.user} />
    </>
  );
}
