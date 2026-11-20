"use client";

import { Check, ChevronsUpDown } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";

import {
  Command,
  CommandEmpty,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/ui/command";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { useRouter } from "@/i18n/navigation";
import { apiFetch, type Membership } from "@/lib/api";

type TenantSwitcherProps = {
  memberships: Membership[];
  activeTenantId: number | null;
};

/**
 * Switching consultancies (RF-005, D-22, D-23).
 *
 * Returns `null` when the user holds one membership or none: with nothing to
 * switch the control is absent from the DOM rather than disabled, because a
 * disabled switcher advertises a capability the person does not have.
 *
 * The switch is an API call, not a client-side selection: the server rotates
 * the session and the new tenant travels in the cookie, so the URL is updated
 * only after the backend has agreed.
 */
export function TenantSwitcher({ memberships, activeTenantId }: TenantSwitcherProps) {
  const t = useTranslations("shell");
  const errors = useTranslations("tenancy");
  const router = useRouter();

  const [open, setOpen] = useState(false);
  const [pendingTenantId, setPendingTenantId] = useState<number | null>(null);
  const [failed, setFailed] = useState(false);

  const current =
    memberships.find((m) => m.tenant_id === activeTenantId) ?? memberships[0];

  // Nothing to switch: the control is absent, not disabled (D-23). The second
  // check is for the compiler — the first already guarantees it.
  if (memberships.length <= 1 || current === undefined) {
    return null;
  }

  async function select(membership: Membership) {
    if (pendingTenantId !== null) {
      return;
    }

    setFailed(false);

    if (membership.tenant_id === activeTenantId) {
      setOpen(false);
      return;
    }

    setPendingTenantId(membership.tenant_id);

    try {
      await apiFetch<{ switched: boolean }>("/api/v1/tenancy/switch", {
        method: "POST",
        body: JSON.stringify({ tenant_id: membership.tenant_id }),
      });

      setOpen(false);
      // The session cookie now names the new tenant; navigate and let the
      // server render it.
      router.replace(`/c/${membership.tenant_slug}/painel`);
      router.refresh();
    } catch {
      setFailed(true);
    } finally {
      setPendingTenantId(null);
    }
  }

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger
        aria-label={t("switch_tenant")}
        className="flex w-full items-center justify-between gap-sm rounded-sm border border-control px-sm py-[6px] text-left"
      >
        <span className="truncate text-label font-semibold text-text-muted">
          {t("switch_tenant")}
        </span>
        <ChevronsUpDown aria-hidden="true" className="size-4 shrink-0 text-text-muted" />
      </PopoverTrigger>

      <PopoverContent className="w-[300px] rounded-md border border-border bg-surface p-md">
        <Command>
          <CommandInput placeholder={t("switcher.search")} />
          <CommandList>
            <CommandEmpty>{t("switcher.empty")}</CommandEmpty>

            {memberships.map((membership) => {
              const isActive = membership.tenant_id === current.tenant_id;
              const isPending = membership.tenant_id === pendingTenantId;

              return (
                <CommandItem
                  key={membership.id}
                  value={`${membership.tenant_name} ${membership.tenant_slug}`}
                  onSelect={() => void select(membership)}
                  aria-busy={isPending || undefined}
                  data-testid={`tenant-option-${membership.tenant_slug}`}
                  className="flex items-center gap-sm"
                >
                  <span
                    aria-hidden="true"
                    className={`h-4 w-0.5 shrink-0 rounded-full ${
                      isActive ? "bg-accent" : "bg-transparent"
                    }`}
                  />
                  <span
                    className={`flex-1 truncate ${
                      isActive ? "font-semibold text-text" : "text-text-muted"
                    }`}
                  >
                    {membership.tenant_name}
                  </span>
                  {isActive ? (
                    <Check aria-hidden="true" className="size-4 shrink-0 text-accent" />
                  ) : (
                    <span aria-hidden="true" className="size-4 shrink-0" />
                  )}
                </CommandItem>
              );
            })}
          </CommandList>
        </Command>

        {failed ? (
          <p role="alert" className="mt-sm text-body-compact leading-compact text-danger">
            {errors("error_switch_failed")}
          </p>
        ) : null}
      </PopoverContent>
    </Popover>
  );
}
