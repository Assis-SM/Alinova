/**
 * Brazilian formatting, in one place (RNF-032).
 *
 * Everything renders through `Intl` with an explicit `pt-BR` locale and an
 * explicit time zone: the server's own locale must never decide how a date
 * looks, or the same instant renders differently on the server and in the
 * browser and React reports a hydration mismatch.
 *
 * ICU inserts U+00A0 (non-breaking space) before the currency symbol in pt-BR.
 * We normalise it to a regular space so the rendered string matches the
 * contract and greps in tests, and so a line can still break where intended.
 */

const TIME_ZONE = "America/Sao_Paulo";

const dateFormatter = new Intl.DateTimeFormat("pt-BR", {
  day: "2-digit",
  month: "2-digit",
  year: "numeric",
  timeZone: TIME_ZONE,
});

const dateTimeFormatter = new Intl.DateTimeFormat("pt-BR", {
  day: "2-digit",
  month: "2-digit",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
  timeZone: TIME_ZONE,
});

const moneyFormatter = new Intl.NumberFormat("pt-BR", {
  style: "currency",
  currency: "BRL",
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

function normaliseSpaces(value: string): string {
  return value.replace(/\u00A0/g, " ");
}

/** `2026-11-11T12:00:00Z` → `11/11/2026` */
export function formatDate(iso: string): string {
  return dateFormatter.format(new Date(iso));
}

/** `2026-11-11T12:00:00Z` → `11/11/2026 09:00` (America/Sao_Paulo) */
export function formatDateTime(iso: string): string {
  return normaliseSpaces(dateTimeFormatter.format(new Date(iso)).replace(",", ""));
}

/** Minor units (cents) → `R$ 1.234,56`. Money never travels as a float. */
export function formatMoney(minorUnits: number): string {
  return normaliseSpaces(moneyFormatter.format(minorUnits / 100));
}
