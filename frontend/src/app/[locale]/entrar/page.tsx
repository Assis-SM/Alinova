import { cookies } from "next/headers";
import { getTranslations } from "next-intl/server";

import { LoginForm } from "@/components/auth/login-form";
import { ThemeToggle } from "@/components/shell/theme-toggle";
import { resolveTheme, THEME_COOKIE } from "@/lib/theme";

export default async function EntrarPage() {
  const t = await getTranslations("auth.login");
  const brand = await getTranslations("common");
  const theme = resolveTheme((await cookies()).get(THEME_COOKIE)?.value);

  return (
    <main className="relative flex min-h-screen flex-col items-center justify-center px-lg">
      <div className="absolute top-lg right-lg">
        <ThemeToggle theme={theme} />
      </div>

      <div className="mb-2xl flex w-full max-w-[420px] flex-col items-start gap-md">
        {/* The brass rule is one of the five accent uses (UI-SPEC § Color). */}
        <span
          aria-hidden="true"
          className="block h-0.5 w-10 rounded-full bg-accent"
        />
        <span className="font-display text-display leading-display font-semibold tracking-display text-text">
          {brand("brand")}
        </span>
      </div>

      <section className="flex w-full max-w-[420px] flex-col gap-lg rounded-md border border-border bg-surface p-xl">
        <header className="flex flex-col gap-sm">
          <h1 className="text-heading leading-heading font-semibold text-text">
            {t("title")}
          </h1>
          <p className="text-body-compact leading-compact text-text-muted">
            {t("subtitle")}
          </p>
        </header>

        <LoginForm />

        {/*
          The "Esqueci minha senha" link is in the approved design but its route
          belongs to plan 01-07. Rendering an anchor to a 404 would be worse than
          omitting it, so the catalogue key stays and the link lands with its
          destination.
        */}
      </section>
    </main>
  );
}
