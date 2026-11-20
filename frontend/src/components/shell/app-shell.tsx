import { getTranslations } from "next-intl/server";
import type { ReactNode } from "react";

import { TenantSwitcher } from "@/components/shell/tenant-switcher";
import { Link } from "@/i18n/navigation";
import type { AuthUser } from "@/lib/api";

type AppShellProps = {
  user: AuthUser;
  activeTenantId: number | null;
  children: ReactNode;
};

/**
 * The authenticated chrome: one sidebar, one active-item indicator, one place
 * the active consultancy is named.
 *
 * The tenant label comes from the tenant's own branding (`styles.label`, exposed
 * as `memberships[].tenant_label`) and never from a hardcoded product string.
 * The switcher is rendered by its own component, which decides to return null
 * when there is nothing to switch (D-23) — absence, not a disabled control.
 */
export async function AppShell({ user, activeTenantId, children }: AppShellProps) {
  const t = await getTranslations("shell");
  const common = await getTranslations("common");

  const active =
    user.memberships.find((m) => m.tenant_id === activeTenantId) ?? user.memberships[0];

  const tenantLabel = active?.tenant_label ?? active?.tenant_name ?? null;

  const futureNav = [
    t("nav.estabelecimentos"),
    t("nav.visitas"),
    t("nav.equipe"),
    t("nav.documentos"),
  ];

  return (
    <div className="flex min-h-screen">
      <aside className="flex w-[248px] shrink-0 flex-col justify-between border-r border-border bg-surface px-md py-lg">
        <div className="flex flex-col">
          <div className="flex flex-col gap-xs">
            <span aria-hidden="true" className="mb-sm block h-0.5 w-6 rounded-full bg-accent" />
            <span className="text-body font-semibold text-text">{common("brand")}</span>
            {tenantLabel ? (
              <span className="text-body-compact leading-compact text-text-muted">
                {tenantLabel}
              </span>
            ) : null}
          </div>

          {active ? (
            <div className="mt-md">
              <TenantSwitcher memberships={user.memberships} activeTenantId={active.tenant_id} />
            </div>
          ) : null}

          <nav className="mt-lg flex flex-col gap-[2px]">
            <Link
              href="/painel"
              aria-current="page"
              className="flex h-10 items-center gap-sm"
            >
              <span aria-hidden="true" className="h-4 w-0.5 rounded-full bg-accent" />
              <span className="text-body-compact font-semibold text-text">
                {t("nav.painel")}
              </span>
            </Link>

            {futureNav.map((label) => (
              <span key={label} aria-disabled="true" className="flex h-10 items-center gap-sm">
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
              <span className="text-body-compact font-semibold text-text">{user.name}</span>
              <span className="text-body-compact leading-compact text-text-muted">
                {user.email}
              </span>
            </span>
          </div>
          <span aria-disabled="true" className="text-body-compact text-text-muted">
            {t("profile_link")}
          </span>
        </div>
      </aside>

      <main className="flex flex-1 flex-col gap-xl px-2xl py-xl">{children}</main>
    </div>
  );
}
