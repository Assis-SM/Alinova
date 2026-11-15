export const THEME_COOKIE = "theme";

export type Theme = "dark" | "light";

/**
 * Dark is the product default (UI-SPEC § Theme). Only an explicit `light`
 * cookie selects light, so a missing or corrupted value never produces a
 * third, half-styled theme.
 */
export function resolveTheme(value: string | undefined): Theme {
  return value === "light" ? "light" : "dark";
}
