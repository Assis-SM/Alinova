import { AccountCard } from "@/components/dashboard/account-card";
import { getTranslations } from "next-intl/server";

import { redirect } from "@/i18n/navigation";
import { getSession } from "@/lib/session";

type PainelPageProps = {
  params: Promise<{ locale: string }>;
};

/**
 * The default entry into the authenticated area.
 *
 * `/pt-BR/painel` is a doorway, not a destination: once the person belongs to a
 * consultancy, the canonical URL carries its slug (D-22) and this route sends
 * them there. With no membership yet — the state before an invitation is
 * accepted — it renders the account view, which is all that is honestly known.
 */
export default async function PainelPage({ params }: PainelPageProps) {
  const { locale } = await params;
  const session = await getSession();

  if (session === null) {
    redirect({ href: "/entrar", locale });
    return null;
  }

  const active =
    session.user.memberships.find((m) => m.tenant_id === session.activeTenantId) ??
    session.user.memberships[0];

  if (active) {
    redirect({ href: `/c/${active.tenant_slug}/painel`, locale });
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
