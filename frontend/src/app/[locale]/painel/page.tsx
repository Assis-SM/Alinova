import { getTranslations } from "next-intl/server";

import { Link, redirect } from "@/i18n/navigation";
import { formatDateTime } from "@/lib/format";
import { getCurrentUser } from "@/lib/session";

/**
 * The authenticated walking skeleton: a shell, the signed-in identity, and
 * nothing it cannot honestly show yet. The tenant label renders only when a
 * membership exists (plan 01-03 fills `memberships`), and the switcher is
 * absent — not disabled — because a user with one consultancy has nothing to
 * switch (D-23).
 */
type LocalePageProps = {
  params: Promise<{ locale: string }>;
};

export default async function PainelPage({ params }: LocalePageProps) {
  const { locale } = await params;
  const user = await getCurrentUser();

  if (user === null) {
    redirect({ href: "/entrar", locale });

    // `redirect` throws; this return exists only so the compiler narrows `user`
    // to non-null below. It cannot infer that across a package boundary.
    return null;
  }

  const t = await getTranslations("dashboard");
  const shell = await getTranslations("shell");
  const common = await getTranslations("common");

  const tenant = user.memberships[0]?.tenant_label;
  const lastSeen = user.last_login_at
    ? formatDateTime(user.last_login_at)
    : common("not_available");

  const futureNav = [
    shell("nav.estabelecimentos"),
    shell("nav.visitas"),
    shell("nav.equipe"),
    shell("nav.documentos"),
  ];

  return (
    <div className="flex min-h-screen">
      <aside className="flex w-[248px] shrink-0 flex-col justify-between border-r border-border bg-surface px-md py-lg">
        <div className="flex flex-col">
          <div className="flex flex-col gap-xs">
            <span aria-hidden="true" className="mb-sm block h-0.5 w-6 rounded-full bg-accent" />
            <span className="text-body font-semibold text-text">
              {common("brand")}
            </span>
            {tenant ? (
              <span className="text-body-compact leading-compact text-text-muted">
                {tenant}
              </span>
            ) : null}
          </div>

          <nav className="mt-xl flex flex-col gap-[2px]">
            <Link
              href="/painel"
              aria-current="page"
              className="flex h-10 items-center gap-sm"
            >
              <span aria-hidden="true" className="h-4 w-0.5 rounded-full bg-accent" />
              <span className="text-body-compact font-semibold text-text">
                {shell("nav.painel")}
              </span>
            </Link>

            {futureNav.map((label) => (
              <span
                key={label}
                aria-disabled="true"
                className="flex h-10 items-center gap-sm"
              >
                <span aria-hidden="true" className="h-4 w-0.5 bg-transparent" />
                <span className="text-body-compact text-text-muted">{label}</span>
              </span>
            ))}
          </nav>
        </div>

        <div className="mt-xl flex flex-col gap-md border-t border-border pt-md">
          <div className="flex items-center gap-sm">
            <span
              aria-hidden="true"
              className="flex size-8 shrink-0 items-center justify-center rounded-full border border-control bg-canvas text-label font-semibold text-text-muted"
            >
              {user.name.slice(0, 1).toUpperCase()}
            </span>
            <span className="flex flex-col">
              <span className="text-body-compact font-semibold text-text">
                {user.name}
              </span>
              <span className="text-body-compact leading-compact text-text-muted">
                {user.email}
              </span>
            </span>
          </div>
          <span aria-disabled="true" className="text-body-compact text-text-muted">
            {shell("profile_link")}
          </span>
        </div>
      </aside>

      <main className="flex flex-1 flex-col gap-xl px-2xl py-xl">
        <header className="flex flex-col gap-xs">
          <h1 className="font-display text-display leading-display font-semibold tracking-display text-text">
            {t("title")}
          </h1>
          <p className="text-body-compact leading-compact text-text-muted">
            {t("greeting", { name: user.name })}
          </p>
        </header>

        <section className="flex w-full max-w-[640px] flex-col rounded-md border border-border bg-surface px-xl py-lg">
          <div className="flex items-center justify-between pb-md">
            <h2 className="text-heading leading-heading font-semibold text-text">
              {t("account.heading")}
            </h2>
            <span className="text-label font-semibold tracking-label text-text-muted uppercase">
              {t("account.status_active")}
            </span>
          </div>

          {[
            { label: t("account.name"), value: user.name },
            { label: t("account.email"), value: user.email },
            { label: t("account.last_seen"), value: lastSeen },
          ].map((row) => (
            <div
              key={row.label}
              className="flex items-baseline gap-md border-t border-border py-md"
            >
              <span className="w-[160px] shrink-0 text-body-compact text-text-muted">
                {row.label}
              </span>
              <span className="text-body text-text tabular-nums">
                {row.value}
              </span>
            </div>
          ))}
        </section>
      </main>
    </div>
  );
}
