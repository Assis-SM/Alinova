import type { NextConfig } from "next";
import createNextIntlPlugin from "next-intl/plugin";

/**
 * next-intl resolves the locale and loads the catalogue through this plugin.
 * Without it, every translated page throws "Couldn't find next-intl config file"
 * at request time — not at build time, so a green `next build` proves nothing.
 */
const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

const nextConfig: NextConfig = {
  /**
   * Cache Components (PPR) is deliberately OFF for Phase 1.
   *
   * The UI contract requires the theme to be resolved from a cookie **in the
   * root layout, during the server render**, so the first paint is already
   * correct (`data-theme` on <html>, no flash). That is a request-time read in
   * the static shell, which Cache Components forbids by construction. The same
   * applies to the session gate on /painel.
   *
   * This is a rendering-model decision, not a preference: revisit it in Phase 4
   * when performance work starts, together with `instant = false` per route.
   */
  cacheComponents: false,
  partialPrefetching: false,

  turbopack: {
    // The git root is a parent directory and an unrelated package-lock.json
    // sits in $HOME; without this Turbopack infers the wrong root and scans it.
    root: process.cwd(),
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default withNextIntl(nextConfig);
