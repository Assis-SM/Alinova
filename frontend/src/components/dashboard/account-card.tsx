import { getTranslations } from "next-intl/server";

import { formatDateTime } from "@/lib/format";
import type { AuthUser } from "@/lib/api";

/**
 * The account card — the one piece of real data the walking skeleton can show.
 *
 * Kept as its own component because two routes render it: `/painel` (signed in
 * with no consultancy selected yet) and `/c/{slug}/painel` (the tenant URL).
 */
export async function AccountCard({ user }: { user: AuthUser }) {
  const t = await getTranslations("dashboard");
  const common = await getTranslations("common");

  const lastSeen = user.last_login_at
    ? formatDateTime(user.last_login_at)
    : common("not_available");

  const rows = [
    { label: t("account.name"), value: user.name },
    { label: t("account.email"), value: user.email },
    { label: t("account.last_seen"), value: lastSeen },
  ];

  return (
    <section className="flex w-full max-w-[640px] flex-col rounded-md border border-border bg-surface px-xl py-lg">
      <div className="flex items-center justify-between pb-md">
        <h2 className="text-heading leading-heading font-semibold text-text">
          {t("account.heading")}
        </h2>
        <span className="text-label font-semibold tracking-label text-text-muted uppercase">
          {t("account.status_active")}
        </span>
      </div>

      {rows.map((row) => (
        <div
          key={row.label}
          className="flex items-baseline gap-md border-t border-border py-md"
        >
          <span className="w-[160px] shrink-0 text-body-compact text-text-muted">
            {row.label}
          </span>
          <span className="text-body text-text tabular-nums">{row.value}</span>
        </div>
      ))}
    </section>
  );
}
