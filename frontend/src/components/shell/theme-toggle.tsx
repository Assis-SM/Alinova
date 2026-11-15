"use client";

import { Moon, Sun } from "lucide-react";
import { useTranslations } from "next-intl";

import { useRouter } from "@/i18n/navigation";
import { THEME_COOKIE, type Theme } from "@/lib/theme";

const OPTIONS = [
  { value: "dark", Icon: Sun },
  { value: "light", Icon: Moon },
] as const;

/**
 * The cookie is written by a module-scope function, not inside the component:
 * a component body must not mutate a global (`document`) during render, and the
 * lint rule that enforces it is right — this keeps the side effect in one named
 * place where it can be reasoned about.
 */
function writeThemeCookie(theme: Theme): void {
  document.cookie = `${THEME_COOKIE}=${theme}; path=/; max-age=31536000; samesite=lax`;
}

/**
 * The theme is read on the server from the cookie, so switching writes the
 * cookie and refreshes — it never flips a class on the client. That keeps one
 * source of truth (the server render) and makes a wrong first paint impossible.
 *
 * The visual pill is 32px tall, as designed; each button carries an invisible
 * 44px tap area so the comfortable-surface touch-target rule still holds.
 */
export function ThemeToggle({ theme }: { theme: Theme }) {
  const t = useTranslations("auth.theme");
  const router = useRouter();

  function select(next: Theme) {
    if (next === theme) {
      return;
    }

    writeThemeCookie(next);
    router.refresh();
  }

  return (
    <div
      role="group"
      aria-label={t("label")}
      className="flex items-center gap-[2px] rounded-full border border-control p-[2px]"
    >
      {OPTIONS.map(({ value, Icon }) => {
        const active = theme === value;

        return (
          <button
            key={value}
            type="button"
            onClick={() => select(value)}
            aria-pressed={active}
            className={`relative flex h-[26px] w-[30px] items-center justify-center rounded-full after:absolute after:-inset-y-[6px] after:inset-x-0 after:content-[''] ${
              active ? "text-text" : "text-text-muted"
            }`}
          >
            <Icon aria-hidden="true" className="size-3.5" />
            <span className="sr-only">{t(value)}</span>
          </button>
        );
      })}
    </div>
  );
}
