import { defineRouting } from "next-intl/routing";

/**
 * One shipped locale in Phase 1 (RNF-031). The structure exists so a second
 * language is a catalogue file and a line here — not a refactor. No `en.json`
 * is created until a second locale is genuinely required.
 */
export const routing = defineRouting({
  locales: ["pt-BR"],
  defaultLocale: "pt-BR",
  localePrefix: "always",
});
